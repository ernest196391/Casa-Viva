/* Pa'llá 3.14.61 · app del mensajero de Casa Viva (PWA). Plan: assets/palla/README.md.
 * Pantallas: 1 Carreras disponibles · 2 Mi carrera · 3 Confirmar entregado · 4 Mi dinero de hoy · 5 Sin conexión (Ayuda).
 * Rutas con «#» (el botón Atrás del teléfono funciona): #carreras · #carrera/ID · #entregado/ID · #problema/ID ·
 * #suelto/ID · #dinero · #ayuda · #ayuda/ID · #ayuda/oferta-ID.
 * Sin conexión: las acciones de la carrera van a una cola (IndexedDB) y se mandan solas al volver la señal, con el
 * mismo cid (el servidor no las repite). «La cojo» sin red NO va a la cola: se enseña la pantalla 5. */
(function () {
	'use strict';
	var CARGA_HTML = '<main class="pl-closed pl-loading" role="status" aria-label="Pa’llá">' + ((window.PALLA && window.PALLA.cargaLuz) || '') + '</main>'; // 3.14.203: carga «Luz» (HTML desde PHP: CVD_Palla::carga_luz)
	var ENT_ICO = '<span class="cv-ent-ico" aria-hidden="true"><svg viewBox="0 0 1000 1000"><path fill="#1A1714" fill-rule="evenodd" d="M600 240A160 160 0 0 1 760 400A160 160 0 0 1 600 560L390 560L390 732A28 28 0 0 1 362 760L268 760A28 28 0 0 1 240 732L240 268A28 28 0 0 1 268 240Z M615.67 386.42A14 14 0 0 1 615.67 413.58L407.4 465.65A14 14 0 0 1 390 452.07L390 347.93A14 14 0 0 1 407.4 334.35Z"/></svg></span>'; // 3.14.203: icono P-flecha de Entrar
	try { localStorage.setItem('palla.rol', 'mensajero'); } catch (e0) { /* 3.14.184: la última app usada es la que abre /palla/inicio/ */ }
	// 2.0 (3-dic, TWA): la app de Android abre esta web en Chrome (Trusted Web Activity) con ?twa=<paquete>. Ahí no hay
	// window.PallaApp nativo: este puente hace lo mismo llamando a la app con intent://puente (PuenteActivity). Chrome solo
	// abre la app tras un toque, así que lo pendiente se junta y sale en el siguiente toque. sessionStorage: solo esta
	// pestaña de la app (la misma web abierta en Chrome normal sigue como web).
	(function () {
		try {
			var q = /[?&]twa=([a-z0-9_.]+)/i.exec(location.search), ss = window.sessionStorage;
			if (q) { ss.setItem('palla.twa', q[1]); }
			var pkg = ss.getItem('palla.twa');
			if (!pkg || window.PallaApp) { return; }
			var ya = {}, pend = null;
			try { ya = JSON.parse(ss.getItem('palla.twa.ya') || '{}') || {}; } catch (e) { ya = {}; }
			var enviar = function () {
				if (!pend) { return; }
				var qs = [];
				for (var k in pend) { if (Object.prototype.hasOwnProperty.call(pend, k)) { qs.push(k + '=' + encodeURIComponent(pend[k])); } }
				pend = null;
				location.href = 'intent://puente?' + qs.join('&') + '#Intent;scheme=pallaapp;package=' + pkg + ';end';
			};
			var poner = function (k, v, p) {
				if (ya[k] === v) { return; }
				ya[k] = v;
				try { ss.setItem('palla.twa.ya', JSON.stringify(ya)); } catch (e) { }
				pend = pend || {};
				for (var x in p) { if (Object.prototype.hasOwnProperty.call(p, x)) { pend[x] = p[x]; } }
				if (navigator.userActivation && navigator.userActivation.isActive) { setTimeout(enviar, 0); }
			};
			document.addEventListener('click', function () { if (pend) { setTimeout(enviar, 0); } }, true);
			window.PallaApp = {
				twa: true,
				setToken: function (t) { if (t) { poner('t', String(t), { token: t }); } },
				setActive: function (a) { poner('a', a ? 1 : 0, { active: a ? 1 : 0 }); },
				setAvailable: function (on, u) { poner('v', (on ? 1 : 0) + ':' + Math.round(u || 0), { available: on ? 1 : 0, until: Math.round(u || 0) }); },
				probarSonido: function () { delete ya.s; poner('s', 1, { sonido: 1 }); delete ya.s; },
				status: function () { return 'activos'; }
			};
		} catch (e) { }
	}());
	var C = window.PALLA || {};
	// Modo práctica (/palla/?practica=1, practica.js): misma app con carreras inventadas; nada toca pedidos reales.
	var P = /[?&]practica=1(?:&|$)/.test(location.search) ? window.PALLA_PRACTICA || null : null;
	var PFX = P ? 'palla.p.' : 'palla.';
	var API = C.api || '/wp-json/casa-viva/v1/palla/';
	var app = document.getElementById('app');
	if (!app) { return; }
	document.documentElement.classList.add('cvx-on');
	document.body.classList.add('cvx-on');

	var state = { token: '', hoy: null, offline: false, blocked: null, toast: '', form: {}, busy: '', queue: [], loading: true, done: {} };
	var toastTimer = 0;

	// ------------------------------------------------------------ Utilidades
	var store = {
		get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
		set: function (k, v) { try { if (v === null) { window.localStorage.removeItem(k); } else { window.localStorage.setItem(k, v); } } catch (e) {} }
	};
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; }
	function money(a, cur) {
		var dec = cur === 'CUP' || Math.abs(a - Math.round(a)) < 0.005 ? 0 : 2;
		var parts = a.toFixed(dec).split('.');
		return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (dec ? ',' + parts[1] : '') + ' ' + cur;
	}
	function moneyText(by) { var out = []; ['USD', 'CUP', 'EUR'].forEach(function (c) { if (by && by[c] > 0) { out.push(money(by[c], c)); } }); return out.join(' + '); }
	function addMoney(a, b) { var o = {}; [a, b].forEach(function (x) { Object.keys(x || {}).forEach(function (k) { o[k] = Math.round(((o[k] || 0) + (+x[k] || 0)) * 100) / 100; }); }); return o; }
	function newCid() { return 'p' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8); }

	var ICONS = {
		pedidos: '<path d="M4 7l8-4 8 4v10l-8 4-8-4z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
		dinero: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M7 9.5v5M17 9.5v5"/>',
		pregunta: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.5v.01"/>',
		bien: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		aviso: '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.5v.01"/>',
		cerrar: '<path d="M6 6l12 12M18 6L6 18"/>',
		tienda: '<path d="M4 10l1.5-5h13L20 10M4 10v10h16V10M4 10h16M9 20v-5h6v5"/>',
		mensaje: '<path d="M4 5h16v11H9l-5 4z"/>',
		sincronizar: '<path d="M20 11a8 8 0 0 0-14.7-3.5M4 4v4h4M4 13a8 8 0 0 0 14.7 3.5M20 20v-4h-4"/>',
		tel: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
		mapa: '<path d="M12 21s-6-5.5-6-11a6 6 0 0 1 12 0c0 5.5-6 11-6 11z"/><circle cx="12" cy="10" r="2"/>',
		senal: '<path d="M2 8.5a15 15 0 0 1 20 0M5.5 12a10 10 0 0 1 13 0M9 15.5a5 5 0 0 1 6 0M12 19v.01M3 3l18 18"/>'
	};
	function icon(name, size) { return '<svg width="' + (size || 24) + '" height="' + (size || 24) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>'; }
	function badge(tone, text) { return '<span class="pl-badge pl-badge--' + tone + '">' + esc(text) + '</span>'; }

	// ------------------------------------------------------------ Cola sin conexión (IndexedDB; si no hay, localStorage)
	var Q = {
		db: null,
		open: function () {
			return new Promise(function (resolve) {
				if (!window.indexedDB) { resolve(null); return; }
				// Si IndexedDB no contesta (bloqueado, modo privado raro), la cola sigue en localStorage.
				var timer = setTimeout(function () { resolve(null); }, 1500);
				var done = function (db) { clearTimeout(timer); Q.db = db; resolve(db); };
				try {
					var rq = window.indexedDB.open(P ? 'palla-practica' : 'palla', 1);
					rq.onupgradeneeded = function () { rq.result.createObjectStore('cola', { keyPath: 'cid' }); };
					rq.onsuccess = function () { done(rq.result); };
					rq.onerror = rq.onblocked = function () { done(null); };
				} catch (e) { done(null); }
			});
		},
		tx: function (mode, fn) {
			return new Promise(function (resolve) {
				try { var t = Q.db.transaction('cola', mode); var r = fn(t.objectStore('cola')); t.oncomplete = function () { resolve(r && r.result); }; t.onerror = function () { resolve(null); }; } catch (e) { resolve(null); }
			});
		},
		all: function () {
			if (!Q.db) { try { return Promise.resolve(JSON.parse(store.get(PFX + 'cola') || '[]')); } catch (e) { return Promise.resolve([]); } }
			return Q.tx('readonly', function (s) { return s.getAll(); }).then(function (r) { return (r || []).sort(function (a, b) { return a.at - b.at; }); });
		},
		put: function (item) {
			if (!Q.db) { return Q.all().then(function (l) { l.push(item); store.set(PFX + 'cola', JSON.stringify(l)); }); }
			return Q.tx('readwrite', function (s) { return s.put(item); });
		},
		del: function (cid) {
			if (!Q.db) { return Q.all().then(function (l) { store.set(PFX + 'cola', JSON.stringify(l.filter(function (x) { return x.cid !== cid; }))); }); }
			return Q.tx('readwrite', function (s) { return s.delete(cid); });
		}
	};

	// ------------------------------------------------------------ Red
	function api(path, body) {
		if (P) { return P.request(path, body); }
		var headers = { 'Accept': 'application/json', 'X-Palla-Token': state.token };
		if (body) { headers['Content-Type'] = 'application/json'; }
		// 3.14.184 (top 8 · 6): con señal mala el fetch podía no volver nunca → «Cargando Pa'llá» infinito. Tope de 15 s.
		var ctl = !body && window.AbortController ? new AbortController() : null, tope = ctl ? setTimeout(function () { ctl.abort(); }, 15000) : 0;
		return fetch(API + path, { method: body ? 'POST' : 'GET', headers: headers, body: body ? JSON.stringify(body) : undefined, cache: 'no-store', credentials: 'omit', signal: ctl ? ctl.signal : undefined })
			.then(function (r) {
				clearTimeout(tope);
				if (r.status === 304) { return { status: 304, offline: false, data: {} }; } // 11-dic: nada cambió, sin cuerpo
				return r.json().catch(function () { return {}; }).then(function (data) { return { status: r.status, offline: r.headers.get('X-Palla-Offline') === '1', data: data || {} }; });
			});
	}
	function blockedFrom(res) {
		if (res.status === 401 || res.status === 403) { state.blocked = { code: res.data.code || '', message: res.data.message || 'No puedes entrar ahora.' }; return true; }
		return false;
	}

	function findCarrera(id) { var l = (state.hoy && state.hoy.carreras) || []; for (var i = 0; i < l.length; i++) { if (String(l[i].id) === String(id)) { return l[i]; } } return null; }
	function findOffer(id) { var l = (state.hoy && state.hoy.ofertas) || []; for (var i = 0; i < l.length; i++) { if (String(l[i].id) === String(id)) { return l[i]; } } return null; }
	function putCarrera(card) {
		if (!state.hoy || !card) { return; }
		var l = state.hoy.carreras.filter(function (c) { return String(c.id) !== String(card.id); });
		if (['pickup', 'route', 'incident', 'delivered'].indexOf(card.stage) !== -1) { l.push(card); }
		state.hoy.carreras = l;
		state.hoy.ofertas = state.hoy.ofertas.filter(function (o) { return String(o.id) !== String(card.id); });
	}

	// Lo que está en la cola se ve ya hecho (hasta que el servidor conteste).
	function applyQueue() {
		if (!state.hoy) { return; }
		state.queue.forEach(function (q) {
			var c = findCarrera(q.order);
			if (!c) { return; }
			c.queued = q.action;
			if (q.action === 'en_camino_tienda' && c.stage === 'pickup') { c.deliveryStatus = 'to_store'; }
			if (q.action === 'recogi' && c.stage === 'pickup') { c.stage = 'route'; }
			if (q.action === 'depositar_dinero') { state.hoy.carreras = state.hoy.carreras.filter(function (x) { return x !== c; }); }
			if (q.action === 'en_tienda' && c.stage === 'pickup') { c.enTienda = c.enTienda || 'cola'; } // seguimiento-vivo-1712
			if (q.action === 'entregado') { c.stage = 'delivered'; c.money = { after: true, bring: '', sentence: 'Se manda solo cuando vuelva la señal. Luego te digo cuánto llevas a la tienda.', fee: c.money.fee, feeText: c.money.feeText }; }
			if (q.action === 'problema') { c.stage = 'incident'; }
			if (q.action === 'hora') { c.eta = q.payload.texto; }
			if (q.action === 'suelto') { state.hoy.carreras = state.hoy.carreras.filter(function (x) { return x !== c; }); }
		});
	}

	var loadSequence = 0;
	function load() {
		var sequence = ++loadSequence;
		// 11-dic (datos móviles): con la huella de lo último recibido; si no cambió, el servidor contesta 304 sin cuerpo.
		var q = !P && state.hoyH && state.hoy && !state.offline ? 'hoy?h=' + encodeURIComponent(state.hoyH) : 'hoy';
		return api(q).then(function (res) {
			if (sequence !== loadSequence) { return; }
			if (blockedFrom(res)) { state.loading = false; render(); return; }
			if (res.status === 304) { state.offline = false; pollOk(); return; }
			if (res.status !== 200 || !res.data.ok) { throw new Error('hoy'); }
			state.blocked = null;
			var before = (state.hoy && !state.offline ? state.hoy.carreras : []).filter(function (c) { return !c.queued && !state.done[c.id]; });
			state.hoy = res.data;
			state.hoyH = res.offline ? '' : (res.data.h || '');
			if (res.offline) { hideOfflineOffers(); }
			// PROPUESTA 2-dic: el servidor manda un enlace nuevo cuando al actual le quedan < 15 días → no caduca mientras se use.
			if (!res.offline && res.data.token && res.data.token !== state.token) { state.token = res.data.token; store.set(PFX + 'k', res.data.token); nativeToken(res.data.token); }
			if (!res.offline) { nativeDisp(res.data.disp); } // 3.14.83: la app de Android se apaga/enciende con el botón (y a su hora)
			if (!res.offline) { newOffers(res.data.ofertas || []); newPasses(res.data.pases || []); checkPushDevice(false); } // 3.14.69.15: bocina si sale una carrera nueva
			var gone = before.filter(function (c) { return !findCarrera(c.id); });
			var passed = gone.filter(function (c) { return c.pase; });
			// 3.14.69.16 (Pedri 25-oct): si la cerró por WhatsApp no es «ya no está a tu nombre», es «entregado».
			var deliveredNow = ((res.data.dinero && res.data.dinero.rows) || []).map(function (r) { return String(r.number); });
			var closed = gone.filter(function (c) { return !c.pase && deliveredNow.indexOf(String(c.number)) !== -1; });
			var lost = gone.filter(function (c) { return !c.pase && deliveredNow.indexOf(String(c.number)) === -1; });
			var notes = passed.map(function (c) { return '✅ ' + c.pase.toName + ' aceptó #' + c.number + '.'; });
			closed.forEach(function (c) { notes.push('✅ #' + c.number + ' entregado.'); });
			if (lost.length) { notes.push(lost.map(function (c) { return '#' + c.number; }).join(', ') + (lost.length === 1 ? ' ya no es tuya' : ' ya no son tuyas') + '. Si tienes el paquete, llama a la tienda.'); }
			if (notes.length) { showToast(notes.join(' ')); }
			state.offline = res.offline;
			if (!res.offline) {
				store.set(PFX + 'hoy', JSON.stringify({ token: state.token, data: Object.assign({}, res.data, { ofertas: [], pases: [] }) }));
			}
			applyQueue();
			state.loading = false;
			render();
			var parte = res.data.parteApp;
			if (!res.offline && route().view === 'cuenta' && parte && state.cuenta && !state.cuentaLoading
				&& (parte.pagado !== state.cuenta.pagado || parte.pendiente !== state.cuenta.pendiente)) { loadCuenta(); }
			trackSync(); // 3.14.71.2: con carreras abiertas, el recorrido
			pollOk();
		}).catch(function () {
			if (sequence !== loadSequence) { return; }
			state.offline = true;
			pollFail();
			if (!state.hoy) {
				try {
					var saved = JSON.parse(store.get(PFX + 'hoy') || 'null');
					state.hoy = saved && saved.token === state.token ? saved.data : null;
				} catch (e) { state.hoy = null; }
				applyQueue();
			}
			hideOfflineOffers();
			state.loading = false;
			render();
		});
	}

	var flushing = false;
	function flush() {
		if (flushing || !state.queue.length) { return Promise.resolve(); }
		flushing = true;
		var list = state.queue.slice();
		var step = function (i) {
			if (i >= list.length) { return Promise.resolve(); }
			var q = list[i];
			return api(q.path || 'carrera', Object.assign({ order: q.order, action: q.action, cid: q.cid }, q.payload)).then(function (res) {
				if (res.status >= 500) { throw new Error('servidor'); }
				if (blockedFrom(res)) { throw new Error('bloqueado'); }
				state.offline = false;
				return Q.del(q.cid).then(function () {
					state.queue = state.queue.filter(function (x) { return x.cid !== q.cid; });
					if (endsCarrera(q.action, res.data.result)) { state.done[q.order] = 1; }
					showToast(res.data.message || ('#' + q.number + ': listo.'));
					return step(i + 1);
				});
			});
		};
		return step(0).catch(function () { state.offline = true; }).then(function () { flushing = false; });
	}

	// ------------------------------------------------------------ Acciones
	function showToast(text) {
		state.toast = String(text || '').replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '').replace(/\s+/g, ' ').trim();
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () { state.toast = ''; render(); }, 6000);
		render();
	}

	// 9-dic: resultado de «La cojo». Un solo sitio para decidir qué se enseña.
	//   won      → es tuya (el servidor manda la carrera; won o yours)
	//   not_yet  → libre pero aún no salió al grupo (PR #356): «Sale en unos segundos» y reintento solo
	//   pending  → apuntado en la ventana de 10 s (PR #359, cvd_ventana_yo): cuenta atrás «Anotado, se decide en X s»
	//              → a los closesIn + 1 s se vuelve a preguntar → won/yours («¡Es tuya!») o taken
	//   taken    → la cogió otro
	function claimOutcome(d) {
		if (d && d.carrera) { return 'won'; }
		var r = (d && d.result) || '';
		if (r === 'won' || r === 'yours') { return 'won'; }
		if (r === 'not_yet') { return 'not_yet'; }
		if (r === 'pending' || r === 'apuntado') { return 'pending'; }
		return 'taken';
	}
	var NOT_YET_EVERY = 4000, NOT_YET_MAX = 180000; // reintento cada 4 s, como mucho 3 min (el respaldo del servidor)
	var PENDING_AFTER = 1000, PENDING_MAX = 90000, PENDING_NET_TRIES = 3; // volver a preguntar a closesIn + 1 s; tope 90 s en total
	function stopNotYet(id) {
		var w = state.notYet; if (!w || (id != null && String(w.id) !== String(id))) { return; }
		clearTimeout(w.timer); state.notYet = null;
	}
	function stopPending(id) {
		var p = state.pending; if (!p || (id != null && String(p.id) !== String(id))) { return; }
		clearTimeout(p.timer); clearInterval(p.tick); state.pending = null;
	}
	function pendingLeft(p) { return Math.max(0, Math.ceil((p.endsAt - Date.now()) / 1000)); }
	function pendingText(p) { var s = pendingLeft(p); return s > 0 ? 'Anotado, se decide en ' + s + ' s' : 'Anotado, decidiendo…'; }
	// La espera tiene su propio estado. Nunca vuelve a insertar una oferta que el servidor retiró.
	function hideOfflineOffers() {
		if (state.hoy) { state.hoy.ofertas = []; state.hoy.pases = []; }
		state.alarm = null;
		alarmStop();
	}

	function forgetOffer(id) {
		loadSequence++;
		if (state.hoy) { state.hoy.ofertas = (state.hoy.ofertas || []).filter(function (o) { return String(o.id) !== String(id); }); }
		if (state.alarm && String(state.alarm.id) === String(id)) { state.alarm = null; alarmStop(); }
	}
	function claim(id, auto) {
		var offer = findOffer(id);
		if (!auto && (state.offline || navigator.onLine === false)) { state.offline = true; showToast('Sin señal. «Sí» espera a que vuelva.'); render(); return; }
		if (!auto && state.busy) { return; }
		if (!auto && state.pending && String(state.pending.id) === String(id)) { return; } // ya apuntado: espera la decisión
		if (!auto) { stopNotYet(); }
		if (!offer && !auto) { return; }
		var kept = (state.pending && String(state.pending.id) === String(id) && state.pending.offer) || (state.notYet && String(state.notYet.id) === String(id) && state.notYet.offer) || offer;
		state.busy = 'cojo-' + id; render();
		api('cojo', { order: kept ? kept.id : id, cid: newCid() }).then(function (res) { // cid nuevo cada vez: pending nunca se repite como duplicado
			state.busy = '';
			if (blockedFrom(res)) { stopNotYet(id); stopPending(id); render(); return; }
			state.offline = false;
			var d = res.data || {}, out = claimOutcome(d), number = d.number || (kept && kept.number) || '';
			if (out === 'won') {
				stopNotYet(id); stopPending(id);
				forgetOffer(id);
				if (d.carrera) { putCarrera(d.carrera); }
				load();
				var zona = d.carrera && d.carrera.customer ? d.carrera.customer.zone : (kept && kept.zone) || '';
				var fee = (d.carrera && d.carrera.money && d.carrera.money.feeText) || (kept && kept.feeText) || '';
				state.fase = { tipo: 'tuya', id: d.carrera ? d.carrera.id : id, zona: zona, fee: fee, at: Date.now() };
				try { if (navigator.vibrate) { navigator.vibrate([40, 60, 40]); } } catch (eV) {}
				go('#resultado/' + (d.carrera ? d.carrera.id : id), true);
				setTimeout(function () {
					if (!state.fase || state.fase.tipo !== 'tuya') { return; }
					var cid = state.fase.id; state.fase = null;
					if (cid && history.replaceState) { history.replaceState(null, '', '#carreras'); } // qa-1712: Atrás desde la carrera → «Carreras», no «#resultado»
					if (cid) { go('#carrera/' + cid); }
				}, 1000);
				return;
			}
			if (d.result === 'parte_tope') { // parte-app-1612: pasó del tope; aviso privado, la carrera sigue libre
				stopNotYet(id); stopPending(id);
				showToast(d.message || 'Ponte al día con la parte de la app para seguir cogiendo carreras.');
				load(); return;
			}
			if (out === 'pending') {
				stopNotYet(id);
				var closes = d.closesIn == null ? 10 : Math.max(0, Math.min(60, parseInt(d.closesIn, 10) || 0));
				var p = state.pending;
				if (!p || String(p.id) !== String(id)) { stopPending(); p = state.pending = { id: id, number: number, offer: kept, since: Date.now(), timer: 0, tick: 0, net: 0 }; }
				clearTimeout(p.timer);
				if (Date.now() - p.since >= PENDING_MAX) { // el servidor sigue sin decidir: no se deja girando
					stopPending(id); showToast('#' + number + ': todavía no se decidió. Mira «Mis carreras» en un momento.'); load(); return;
				}
				p.endsAt = Date.now() + closes * 1000;
				if (!p.tick) { p.tick = setInterval(function () { if (state.pending) { render(); } }, 1000); } // cuenta atrás en vivo
				p.timer = setTimeout(function () { claim(id, true); }, closes * 1000 + PENDING_AFTER);
				render(); return;
			}
			if (out === 'not_yet') {
				// Se queda en «Libres» con «Sale en unos segundos…» y se reintenta sola (acotado).
				var w = state.notYet;
				if (!w || String(w.id) !== String(id)) { stopNotYet(); w = state.notYet = { id: id, offer: kept, since: Date.now(), timer: 0 }; }
				if (Date.now() - w.since >= NOT_YET_MAX) { stopNotYet(id); showToast('#' + number + ' todavía no salió. Toca «Sí» en un momento.'); render(); return; }
				clearTimeout(w.timer);
				w.timer = setTimeout(function () { claim(id, true); }, NOT_YET_EVERY);
				if (!auto) { showToast('#' + number + ' sale en unos segundos.'); }
				render(); return;
			}
			// taken
			stopNotYet(id); stopPending(id);
			forgetOffer(id);
			state.fase = { tipo: 'otro', at: Date.now(), messenger: d.messenger || '' };
			go('#resultado', true);
			setTimeout(function () { if (state.fase && state.fase.tipo === 'otro') { state.fase = null; go('#carreras'); } }, 3000);
			load(); // refresca «Libres»
		}).catch(function () {
			// Sin red no se pone en cola: otro mensajero puede cogerla antes.
			state.busy = ''; state.offline = true;
			var p = state.pending;
			if (p && String(p.id) === String(id) && p.net < PENDING_NET_TRIES && Date.now() - p.since < PENDING_MAX) {
				p.net++; clearTimeout(p.timer); p.timer = setTimeout(function () { claim(id, true); }, 3000); render(); return;
			}
			stopPending(id); stopNotYet(id);
			showToast('Sin señal. «Sí» necesita conexión.');
			render();
		});
	}

	/** Pasar / aceptar / no / cancelar un pase. Necesita señal: lo contesta otra persona, no se guarda en la cola. */
	function passCall(pathName, body, busyKey, after) {
		if (state.busy) { return; }
		state.busy = busyKey; render();
		api(pathName, Object.assign({ cid: newCid() }, body)).then(function (res) {
			state.busy = '';
			if (blockedFrom(res)) { render(); return; }
			state.offline = false;
			var d = res.data || {};
			if (d.result === 'bad_to') { state.form.err = d.message; render(); return; }
			if (d.result === 'pass_busy') { showToast(d.message); return; }
			if (d.result === 'pass_accepted') { forgetOffer(body.order); }
			if (d.carrera) { putCarrera(d.carrera); }
			state.form = {};
			showToast(d.message || 'Listo.');
			after(d);
			load();
		}).catch(function () { state.busy = ''; state.offline = true; showToast('Para pasar o aceptar una carrera necesitas señal. Prueba otra vez en un momento.'); });
	}

	/** La carrera sale de «Mis carreras» por algo que hizo el mensajero (no avisar «ya no está a tu nombre»). */
	function endsCarrera(action, result) {
		return ['entregado', 'suelto', 'depositar_dinero'].indexOf(action) !== -1 || ['not_now', 'not_found', 'test'].indexOf(result) !== -1;
	}

	function act(c, action, payload, pathName) {
		var where = pathName || 'carrera';
		if (state.busy) { return; }
		var item = { cid: newCid(), order: c.id, number: c.number, action: action, path: where, payload: payload || {}, at: Date.now() };
		state.busy = action + '-' + c.id; render();
		api(where, Object.assign({ order: c.id, action: action, cid: item.cid }, item.payload)).then(function (res) {
			state.busy = '';
			if (res.status >= 500) { throw new Error('servidor'); }
			if (blockedFrom(res)) { render(); return; }
			state.offline = false;
			var d = res.data;
			if (d.carrera) { putCarrera(d.carrera); } else if (d.stage) { state.hoy.carreras = state.hoy.carreras.filter(function (x) { return String(x.id) !== String(c.id); }); }
			if (d.result === 'needs_amount') { state.form.err = d.message; render(); return; }
			if (d.result === 'problem_empty' || d.result === 'eta_empty') { state.form.err = d.message; render(); return; }
			state.form = {}; draftClear();
			if (endsCarrera(action, d.result)) { state.done[c.id] = 1; }
			showToast(d.message);
			if (action === 'depositar_dinero' && (d.result === 'cash_deposited' || d.result === 'cash_already')) { state.confirmarDeposito = null; go('#carreras', true); load(); return; }
			if (action === 'entregado' && (d.result === 'delivered' || d.result === 'already')) { go('#hecho/' + c.id, true); load(); return; }
			go(d.result === 'released' ? '#carreras' : '#carrera/' + c.id, true);
			load();
		}).catch(function () {
			state.busy = '';
			Q.put(item).then(function () {
				state.queue.push(item);
				state.offline = true;
				state.form = {};
				applyQueue();
				showToast('Sin conexión: quedó guardado. Se manda solo cuando vuelva la señal.');
				go(action === 'entregado' ? '#hecho/' + c.id : (action === 'suelto' ? '#carreras' : '#carrera/' + c.id), true);
			});
		});
	}

	// ------------------------------------------------------------ Navegación
	function route() {
		var h = (location.hash || '').replace(/^#/, '');
		var p = h.split('/');
		return { view: p[0] || 'carreras', id: p[1] || '' };
	}
	function currentHash() { return location.hash || (state.blocked ? '#entrar' : '#carreras'); }
	var backPending = false;
	function go(hash, replace) {
		if (currentHash() === hash) { render(); return; }
		if (!history.pushState || !history.replaceState) {
			if (replace) { location.replace(hash); } else { location.hash = hash; }
			return;
		}
		var previous = replace ? (history.state || {}).pallaFrom : currentHash();
		history[replace ? 'replaceState' : 'pushState']({ pallaFrom: previous || null }, '', hash);
		routeChanged();
	}
	function goBack(parent) {
		if (backPending) { return; }
		if (currentHash() !== parent && history.state && history.state.pallaFrom === parent) {
			backPending = true;
			history.back();
			return;
		}
		go(parent, true);
	}

	// ------------------------------------------------------------ Pantallas
	function nav(current) {
		var pending = state.hoy && state.hoy.dinero && state.hoy.dinero.pendingText;
		var item = function (hash, ic, label, key, dot) {
			return '<a href="' + hash + '"' + (current === key ? ' aria-current="page"' : '') + '>' + icon(ic) + (dot ? '<b aria-hidden="true">!</b>' : '') + '<span>' + label + '</span></a>';
		};
		return '<nav class="pl-nav" aria-label="Menú">' + item('#carreras', 'pedidos', 'Carreras', 'carreras') + item('#dinero', 'dinero', 'Mi dinero', 'dinero', !!pending) + item('#ayuda', 'pregunta', 'Ayuda', 'ayuda') + '</nav>';
	}
	// 3.14.69.16 «Ir» (Ernesto 27-oct: «que la app lo lleve a la ubicación del cliente»): en Android abre la app de mapas
	// que tenga (Google Maps, OsmAnd, Maps.me… funcionan sin datos si tiene el mapa bajado) en el punto exacto si el pedido
	// tiene coordenadas (_cvd_map_url de OpenStreetMap), o buscando la dirección; en otro teléfono, el mapa web.
	function goUrl(c) {
		var cu = c.customer || {}, m = /mlat=(-?\d+(?:\.\d+)?)&mlon=(-?\d+(?:\.\d+)?)/.exec(c.map || '');
		var where = [cu.address, cu.zone, 'La Habana', 'Cuba'].filter(Boolean).join(', ');
		if (!/Android/i.test(navigator.userAgent)) { return c.map || 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(where); }
		if (m) { return 'geo:' + m[1] + ',' + m[2] + '?q=' + m[1] + ',' + m[2] + '(' + encodeURIComponent('#' + c.number + ' ' + (cu.first || '')) + ')'; }
		return 'geo:0,0?q=' + encodeURIComponent(where);
	}
	// 3.14.69.17: la ubicación del teléfono en 6 s como mucho (si no, se entrega igual, sin ubicación). Solo con buena precisión.
	function withGeo(cb) {
		if (P || !navigator.geolocation) { cb({}); return; }
		var done = false, finish = function (g) { if (done) { return; } done = true; clearTimeout(t); cb(g); };
		var t = setTimeout(function () { finish({}); }, 6000);
		navigator.geolocation.getCurrentPosition(function (p) {
			finish(p.coords.accuracy <= 200 ? { lat: +p.coords.latitude.toFixed(6), lon: +p.coords.longitude.toFixed(6), acc: Math.max(1, Math.round(p.coords.accuracy)) } : {});
		}, function () { finish({}); }, { enableHighAccuracy: true, timeout: 5500, maximumAge: 60000 });
	}
	// ------------------------------------------------------------ Recorrido (3.14.71.2, Ernesto 28-oct: «como Mandao»)
	// Con carreras abiertas: la posición cada 30 s si se mueve (o 50 m), en lotes cada minuto; sin señal se guardan y se
	// mandan al volver. En la app de Android lo hace la app (también con la pantalla apagada): aquí solo se le avisa.
	var trk = { watch: null, buf: null, last: null, timer: 0, sending: false };
	function trackSync() {
		var active = !P && !!(state.hoy && state.hoy.carreras && state.hoy.carreras.length);
		if (NATIVE) { try { if (NATIVE.setActive) { NATIVE.setActive(active); } } catch (e) {} return; }
		if (!navigator.geolocation) { return; }
		if (trk.buf === null) { try { trk.buf = JSON.parse(store.get(PFX + 'trk') || '[]') || []; } catch (e) { trk.buf = []; } }
		if (active && trk.watch === null) {
			trk.watch = navigator.geolocation.watchPosition(onPos, function () {}, { enableHighAccuracy: true, maximumAge: 15000, timeout: 30000 });
			trk.timer = setInterval(trackFlush, 8000); // seguimiento-vivo-1712: en vivo (antes, lotes cada 60 s)
		} else if (!active && trk.watch !== null) {
			navigator.geolocation.clearWatch(trk.watch); trk.watch = null; clearInterval(trk.timer); trackFlush();
		}
	}
	function meters(a, b) {
		var r = Math.PI / 180, x = Math.pow(Math.sin((b.lat - a.lat) * r / 2), 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.pow(Math.sin((b.lon - a.lon) * r / 2), 2);
		return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(x)));
	}
	function onPos(p) {
		var c = p.coords;
		if (c.accuracy > 150) { return; }
		var pt = { lat: +c.latitude.toFixed(5), lon: +c.longitude.toFixed(5), acc: Math.round(c.accuracy), t: Math.round((p.timestamp || Date.now()) / 1000) };
		// seguimiento-vivo-1712: un punto cada 5–10 s al moverse (≥ 10 m) y cada 30 s si está quieto (antes 30 s / 50 m).
		if (trk.last && (pt.t - trk.last.t < 5 || (meters(trk.last, pt) < 10 && pt.t - trk.last.t < 30))) { return; }
		trk.last = pt;
		trk.buf.push(pt);
		trk.buf = trk.buf.slice(-240);
		store.set(PFX + 'trk', JSON.stringify(trk.buf));
	}
	function trackFlush() {
		if (!trk.buf || !trk.buf.length || trk.sending) { return; }
		var batch = trk.buf.slice();
		trk.sending = true;
		var vv = vmap.calc && Date.now() - vmap.calc.at < 60000 ? { order: vmap.calc.order, pct: vmap.calc.pct, eta: vmap.calc.eta, tramo: vmap.calc.tramo } : null;
		api('ubicacion', vv ? { points: batch, vivo: vv } : { points: batch }).then(function (res) {
			trk.sending = false;
			if (res.status !== 200 || !res.data.ok) { return; }
			trk.buf = trk.buf.slice(batch.length);
			store.set(PFX + 'trk', JSON.stringify(trk.buf));
			if (res.data.arrived && res.data.arrived.length) { showToast('📍 ' + res.data.arrived.map(function (n) { return '#' + n; }).join(', ') + ': avisamos de que llegaste.'); load(); }
			else if (res.data.enTienda && res.data.enTienda.length) { load(); } // «Llegué a la tienda» automático (≤ 120 m)
		}).catch(function () { trk.sending = false; }); // sin señal: se queda guardado para el próximo minuto
	}
	// 3.14.69.16 (Pedri 25-oct: «lo tocas y no se nota»): el botón gira mientras actualiza.
	function refreshBtn() {
		return '<button type="button" class="pl-btn pl-btn--icon' + (state.busy === 'refresh' ? ' pl-btn--busy pl-spin' : '') + '" data-act="refresh" aria-label="Actualizar">' + icon('sincronizar', 22) + '</button>';
	}
	function offlineBar(text) {
		if (!state.offline) { return ''; }
		var q = state.queue.length ? ' ' + state.queue.length + (state.queue.length === 1 ? ' acción guardada.' : ' acciones guardadas.') : '';
		return '<div class="pl-offline" role="status">' + icon('senal') + '<span>' + esc((text || 'Sin conexión. Lo que ves es de la última vez.') + q) + '</span></div>';
	}
	function stageBadge(c) {
		if (c.queued) { return badge('muted', 'Guardado'); }
		return { pickup: badge('warning', 'Por recoger'), route: badge('info', 'En camino'), incident: badge('danger', 'Problema avisado'), delivered: badge('success', 'Entregado') }[c.stage] || '';
	}

	// ------------------------------------------------------------ Avisos push (3.14.69.1)
	// El teléfono se da de alta en Core (POST palla/push, con cookie): llega una señal y /palla/sw.js enseña el último aviso.
	function pushSupported() { return !P && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && location.protocol === 'https:'; }
	function pushAllowed() { return pushSupported() && state.hoy && state.hoy.push && state.hoy.push.allowed && state.hoy.push.key; }
	function checkPushDevice(force) {
		if (NATIVE || P || !pushAllowed() || state.pushChecking || (!force && state.pushDevice != null)) { return; }
		if (force) { state.pushDevice = null; }
		state.pushChecking = true;
		var token = state.token;
		Promise.all([
			navigator.serviceWorker.getRegistration().then(function (reg) { return reg ? reg.pushManager.getSubscription() : null; }),
			fetch(API + 'push', { credentials: 'include', cache: 'no-store', headers: { 'X-Palla-Token': state.token } })
				.then(function (res) { if (!res.ok) { throw new Error('push'); } return res.json(); })
		]).then(function (items) {
			if (state.token !== token) { return; }
			state.pushDevice = !!(items[0] && items[1].web && Notification.permission === 'granted');
		}).catch(function () { state.pushDevice = null; }).then(function () { state.pushChecking = false; render(); });
	}

	function pushState() { if (!pushAllowed()) { return 'none'; } if (Notification.permission === 'denied') { return 'denied'; } return Notification.permission === 'granted' && store.get(PFX + 'push') ? 'on' : 'off'; }
	function keyBytes(b64) { var pad = '='.repeat((4 - b64.length % 4) % 4), raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(raw.length); for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); } return out; }
	function pushCall(method, endpoint) {
		return fetch(API + 'push', { method: method, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Palla-Token': state.token }, body: JSON.stringify({ endpoint: endpoint }), credentials: 'include', cache: 'no-store' }).then(function (r) { return r.json(); });
	}
	// palla-refresco-sonido-1812: el iPhone solo deja sonar si el sonido arranca DENTRO del toque. Se crea/reanuda el
	// audio y se toca un silencio ahora mismo (síncrono), y la bocina justo después.
	function unlockSound() {
		var ctx = audioCtx();
		if (!ctx) { return null; }
		try { var b = ctx.createBuffer(1, 1, 22050), src = ctx.createBufferSource(); src.buffer = b; src.connect(ctx.destination); src.start(0); } catch (e) {}
		if (ctx.state !== 'running' && ctx.resume) { try { ctx.resume().catch(function () {}); } catch (e) {} }
		return ctx;
	}
	function honkNow() {
		var ctx = unlockSound();
		if (!ctx) { return false; }
		if (ctx.state === 'running') { honk(); return true; }
		if (ctx.resume) { ctx.resume().then(function () { honk(); }).catch(function () {}); }
		return true;
	}
	function isIOS() { var ua = navigator.userAgent || ''; return /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1); }
	// Tras activar: aviso de prueba REAL desde la tienda (pasa por el mismo camino que una carrera).
	function pruebaReal(prefijo) {
		return fetch(API + 'push/prueba', { method: 'POST', headers: { 'Accept': 'application/json', 'X-Palla-Token': state.token }, credentials: 'include', cache: 'no-store' }).then(function (r) { return r.json(); })
			.then(function (d) {
				if (d && d.sent) { showToast(prefijo + ' Te mandamos un aviso de prueba: debe salirte «Prueba de Pa\'llá».' + (isIOS() ? ' Si sale pero no suena, revisa el interruptor de silencio del iPhone y el volumen.' : '')); }
				else { showToast(prefijo + ((d && d.message) ? ' ' + d.message : '')); }
			}).catch(function () { showToast(prefijo); });
	}
	function pushOn() {
		// palla-pedri-safearea-1812: antes, si no se podían activar, el botón no hacía nada y no decía por qué.
		if (state.busy) { return; }
		if (P) { showToast('Sal de Práctica para activar avisos.'); return; }
		if (NATIVE) { showToast('En la app de Pa\'llá los avisos ya vienen activados.'); return; }
		if (!pushSupported()) { showToast('Ábrelo en Chrome (o instala Pa\'llá en la pantalla de inicio), no desde WhatsApp.'); return; }
		if (Notification.permission === 'denied') { showToast(isIOS() ? 'Las notificaciones están bloqueadas: iPhone → Ajustes → Notificaciones → Pa\'llá → Permitir notificaciones.' : 'Activa las notificaciones de casaviva.company en los ajustes de Chrome (⋮ → Configuración → Notificaciones).'); return; }
		if (!pushAllowed()) { showToast(state.hoy ? 'Los avisos no están disponibles para tu cuenta ahora. Escríbele a la tienda.' : 'Espera a que cargue Pa\'llá y prueba otra vez.'); return; }
		honkNow(); // palla-refresco-sonido-1812: suena en este mismo toque
		state.busy = 'push'; render();
		Notification.requestPermission().then(function (perm) {
			if (perm !== 'granted') { throw new Error('permiso'); }
			return navigator.serviceWorker.ready;
		}).then(function (reg) {
			return reg.pushManager.getSubscription().then(function (sub) { return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(state.hoy.push.key) }); });
		}).then(function (sub) {
			return pushCall('POST', sub.endpoint).then(function (d) { if (!d || !d.subscribed) { throw new Error('core'); } store.set(PFX + 'push', sub.endpoint); state.pushDevice = true; });
		}).then(function () { state.busy = ''; render(); pruebaReal('🔔 Avisos activados.'); })
			.catch(function (e) { state.busy = ''; showToast(e && e.message === 'permiso' ? 'Sin permiso no te podemos avisar. Si cambias de idea: Chrome → ⋮ → Configuración → Notificaciones.' : 'No se pudieron activar los avisos ahora. Prueba otra vez con señal.'); });
	}
	function pushOff() {
		var ep = store.get(PFX + 'push');
		store.set(PFX + 'push', null); state.pushDevice = false;
		navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) { if (sub) { ep = sub.endpoint; return sub.unsubscribe(); } })
			.then(function () { return ep ? pushCall('DELETE', ep) : null; }).catch(function () {}).then(function () { showToast('Avisos desactivados en este móvil.'); });
	}
	// «Probar aquí»: aviso hecho por el propio teléfono (si no sale, Android tiene los avisos bloqueados o en silencio).
	function pushLocal() {
		honkNow(); // palla-refresco-sonido-1812
		navigator.serviceWorker.ready.then(function (reg) { return reg.showNotification('🔔 Prueba en este móvil', { body: 'Si ves esto, el móvil deja enseñar avisos de Pa\'llá.', icon: C.icon192 || undefined, tag: 'palla-local', renotify: true, vibrate: [300, 120, 300] }); })
			.then(function () { showToast('Mira arriba en el móvil: debe salir «Prueba en este móvil».'); }, function () { showToast('El móvil no deja enseñar avisos. Ajustes → Apps → Chrome → Notificaciones.'); });
	}
	// «Probar desde la tienda»: Core manda un aviso de verdad por internet (cierra la app para verlo como llegará).
	function pushTest() {
		if (state.busy) { return; }
		honkNow(); // palla-refresco-sonido-1812
		state.busy = 'push-test'; render();
		fetch(API + 'push/prueba', { method: 'POST', headers: { 'Accept': 'application/json', 'X-Palla-Token': state.token }, credentials: 'include', cache: 'no-store' }).then(function (r) { return r.json(); })
			.then(function (d) { state.busy = ''; showToast(d && d.sent ? 'Enviado. Cierra la app y espera un minuto: debe sonar «Prueba de Pa\'llá».' : ((d && d.message) || 'No se pudo enviar ahora.')); })
			.catch(function () { state.busy = ''; showToast('Sin señal: prueba otra vez con internet.'); });
	}
	// ------------------------------------------------------------ Sonido de «carrera nueva» (3.14.69.15, Ernesto 27-oct)
	// Con la app abierta: si sale una carrera libre nueva, suena una bocina, vibra y sale arriba «🛵 Carrera nueva», y se
	// repite cada 3 s hasta que el mensajero toque la pantalla (máx. 5 min). El teléfono solo deja sonar después de un
	// primer toque («Activar sonido» o cualquier toque). «Esperando carreras» deja la pantalla encendida (Wake Lock) para
	// que no se apague. Sin Google ni VPN; con la app cerrada no suena (eso es ntfy / la app instalable).
	var snd = { ctx: null, seen: null, timer: 0, until: 0, lock: null };
	function audioCtx() {
		var A = window.AudioContext || window.webkitAudioContext;
		if (!A) { return null; }
		if (!snd.ctx) { try { snd.ctx = new A(); } catch (e) { return null; } }
		if (snd.ctx.state === 'suspended') { snd.ctx.resume().catch(function () {}); }
		return snd.ctx;
	}
	function soundReady() { return !!(snd.ctx && snd.ctx.state === 'running'); }
	// iconos-1712: el vehículo del mensajero (moto, bici…) para su icono en el mapa. En práctica, ?veh=bici|triciclo|…
	function miVehiculo() {
		if (P) { return (/[?&]veh=([a-z-]+)/.exec(location.search) || [])[1] || 'moto'; }
		var yo = state.hoy && state.hoy.yo;
		return (yo && (yo.vehiculo || yo.vehicle)) || 'moto';
	}
	function honk() { // bocina de moto: dos pitidos fuertes, distintos de WhatsApp
		var ctx = audioCtx();
		if (!ctx || ctx.state !== 'running') { return; }
		[0, 0.34].forEach(function (d) {
			var t = ctx.currentTime + d, g = ctx.createGain();
			g.gain.setValueAtTime(0.0001, t);
			g.gain.exponentialRampToValueAtTime(1.0, t + 0.02); // 11-dic: más fuerte (antes 0.6)
			g.gain.setValueAtTime(1.0, t + 0.22);
			g.gain.exponentialRampToValueAtTime(0.0001, t + 0.28);
			g.connect(ctx.destination);
			[660, 880].forEach(function (f) { var o = ctx.createOscillator(); o.type = 'square'; o.frequency.setValueAtTime(f, t); o.connect(g); o.start(t); o.stop(t + 0.3); });
		});
	}
	function alarmTick() {
		if (!state.alarm || Date.now() > snd.until) { alarmStop(); return; }
		honk();
		if (navigator.vibrate) { try { navigator.vibrate([600, 150, 600, 150, 600]); } catch (e) {} }
	}
	function alarmStart(fresh) {
		var o = fresh[0];
		state.alarm = { id: o.id, number: o.number, zone: o.zone || '', more: fresh.length - 1 };
		// 29-oct (prueba con Ernesto: «se quedó más de 1 min vibrando»): dentro de la app de Android suena SOLO la bocina de
		// Android (30 s, se calla con volumen o encendido); aquí queda el cartel. En el navegador, 30 s como mucho (antes 5 min).
		if (NATIVE) { return; }
		if (state.hoy && state.hoy.disp && !state.hoy.disp.on) { return; } // 3.14.83: desconectado, no suena
		snd.until = Date.now() + 30000;
		clearInterval(snd.timer);
		alarmTick();
		snd.timer = setInterval(alarmTick, 3000);
	}
	function alarmStop() {
		clearInterval(snd.timer);
		snd.timer = 0;
		if (navigator.vibrate) { try { navigator.vibrate(0); } catch (e) {} }
	}
	/** Cada vez que llega la lista: ¿hay alguna carrera libre que no estaba? (la 1.ª vez solo se apunta lo que hay). */
	function newPasses(list) {
		var ids = list.map(function (p) { return String(p.id) + ':' + (p.at || ''); });
		var seen = state.seenPasses || [];
		state.seenPasses = ids;
		if (!ids.some(function (id) { return seen.indexOf(id) === -1; })) { return; }
		if (document.visibilityState !== 'hidden') {
			honk();
			if (navigator.vibrate) { navigator.vibrate([250, 100, 250]); }
		}
	}
	function newOffers(list) {
		var ids = list.map(function (o) { return String(o.id); });
		var seen = snd.seen;
		if (!seen) { try { seen = JSON.parse(store.get(PFX + 'vistas') || 'null'); } catch (e) { seen = null; } }
		snd.seen = ids;
		store.set(PFX + 'vistas', JSON.stringify(ids));
		if (state.alarm && ids.indexOf(String(state.alarm.id)) === -1) { state.alarm = null; alarmStop(); } // ya la cogió otro
		if (!seen) { return; }
		var fresh = list.filter(function (o) { return seen.indexOf(String(o.id)) === -1; });
		if (fresh.length) { alarmStart(fresh); }
		if (fresh.length && state.verInicio) { state.verInicio = false; } // palla-oferta-vivo-1812: una carrera nueva abre directo la oferta
	}
	function waiting() { return store.get(PFX + 'espera') === '1'; }
	function lockScreen() {
		if (!waiting() || snd.lock || !('wakeLock' in navigator) || document.visibilityState !== 'visible') { return; }
		navigator.wakeLock.request('screen').then(function (l) { snd.lock = l; l.addEventListener('release', function () { snd.lock = null; }); }).catch(function () {});
	}
	function waitOn() {
		audioCtx();
		store.set(PFX + 'espera', '1');
		store.set(PFX + 'espera-desde', String(Date.now()));
		lockScreen();
		showToast('wakeLock' in navigator ? '🛵 Esperando carreras: la pantalla se queda encendida y suena cuando salga una.' : 'Este móvil no deja mantener la pantalla encendida desde la app: sube «Suspender después de» en Ajustes → Pantalla. El sonido sí está activado.');
		setTimeout(honk, 150);
	}
	function waitOff() {
		store.set(PFX + 'espera', null);
		if (snd.lock) { snd.lock.release().catch(function () {}); snd.lock = null; }
		showToast('Listo: la pantalla ya se puede apagar.');
	}
	function alarmBar() {
		var a = state.alarm;
		if (!a) { return ''; }
		return '<a class="pl-alarm" href="#carreras" data-act="alarm-ver" role="alert">🛵 <span><b>Carrera nueva #' + esc(a.number) + '</b>' + (a.zone ? ' · ' + esc(a.zone) : '') + (a.more > 0 ? ' (y ' + a.more + ' más)' : '') + ' — toca para verla</span></a>';
	}
	function waitBar() {
		if (!waiting()) { return ''; }
		return '<div class="pl-wait" role="status"><span>🛵 <b>Esperando carreras</b> · ' + (soundReady() ? 'pantalla encendida, suena al salir una' : 'toca la pantalla una vez para activar el sonido') + '</span><button type="button" class="pl-btn pl-btn--link" data-act="wait-off">Parar</button></div>';
	}
	// 3.14.69.18: dentro de la app de Android (puente window.PallaApp) los avisos y el sonido los hace la app, aunque esté
	// cerrada (ntfy del VPS, sin Google): aquí no hace falta «Activar sonido».
	var NATIVE = !P && window.PallaApp && typeof window.PallaApp.setToken === 'function' ? window.PallaApp : null;
	function nativeToken(token) { if (NATIVE && token) { try { NATIVE.setToken(token); } catch (e) {} } }
	function nativeStatus() { try { return NATIVE && NATIVE.status ? String(NATIVE.status()) : ''; } catch (e) { return ''; } }
	function nativePerms() {
		if (!NATIVE || typeof NATIVE.getPermissions !== 'function') { return null; }
		try {
			var raw = NATIVE.getPermissions();
			return typeof raw === 'string' ? JSON.parse(raw) : (raw || null);
		} catch (e) { return null; }
	}
	window.addEventListener('palla-perms', function () {
		try { if (typeof render === 'function' && state && state.hoy) { render(); } } catch (e) {}
	});
	// 3.14.69.16 (Ernesto 27-oct: «quitar botones innecesarios y textos explicativos»): una sola línea, sin explicación.
	function soundCard() {
		if (waiting() || NATIVE) { return ''; }
		return '<button type="button" class="pl-btn pl-btn--secondary pl-btn--block" data-act="' + (soundReady() ? 'wait-on' : 'snd-on') + '">' + (soundReady() ? '🛵 Esperando carreras' : '🔊 Activar sonido') + '</button>';
	}
	// Cualquier toque: deja sonar al teléfono y para la bocina (sin redibujar aquí, para no perder el toque).
	document.addEventListener('pointerdown', function () {
		audioCtx();
		if (snd.timer) { alarmStop(); if (route().view === 'carreras') { state.alarm = null; } }
	}, true);

	// 3.14.69.16: los avisos del navegador van por Google y en Cuba no son fiables: ya no se ofrecen en Carreras (sigue la
	// línea en Ayuda para quien ya los tiene). Los avisos de verdad llegarán con la app instalable.
	function pushCard() { return ''; }

	// 3.14.83 (Ernesto 29-oct, «como La Nave»): 🟢 Disponible (le suenan las carreras) / ⚪ No disponible (no le llega nada
	// y la app de Android se apaga). Sus zonas y su hora de fin en Ajustes. El GPS no se usa para esto.
	function dispCard() {
		var dp = state.hoy && state.hoy.disp;
		if (!dp) { return ''; }
		var zonas = (dp.zonas || []).length ? dp.zonas.join(', ') : 'todas las zonas';
		var dot = function (c) { return '<span aria-hidden="true" style="display:inline-block;width:14px;height:14px;border-radius:50%;background:' + c + ';margin-right:8px;vertical-align:-1px"></span>'; };
		if (dp.on) {
			return '<section class="pl-card" style="border-left:6px solid #2E7D32"><div class="pl-row" style="align-items:center"><span class="pl-strong">' + dot('#2E7D32') + 'Disponible</span><a href="#ajustes" class="pl-btn pl-btn--link">Ajustes</a></div>'
				+ '<div class="pl-muted">' + esc(((dp.zonas || []).length ? (dp.solo ? 'Solo ' : 'Te suenan todas · tus zonas: ') + zonas : 'Te suenan todas las carreras') + (dp.untilText ? ' · hasta las ' + dp.untilText : '')) + '</div>'
				+ '<button type="button" class="pl-btn pl-btn--secondary pl-btn--block' + (state.busy === 'disp' ? ' pl-btn--busy' : '') + '" data-act="disp-off">Desconectarme</button></section>';
		}
		return '<section class="pl-card" style="border-left:6px solid #9E9E9E"><div class="pl-row" style="align-items:center"><span class="pl-strong">' + dot('#BDBDBD') + 'No disponible</span><a href="#ajustes" class="pl-btn pl-btn--link">Ajustes</a></div>'
			+ '<div class="pl-muted">No te llegan carreras.</div>'
			+ '<button type="button" class="pl-btn pl-btn--primary pl-btn--block' + (state.busy === 'disp' ? ' pl-btn--busy' : '') + '" data-act="disp-on">Conectarme</button></section>';
	}
	function screenAjustes() {
		var dp = (state.hoy && state.hoy.disp) || { zonas: [], todas: [], solo: false, hasta: '' };
		var horas = ['', '12:00', '14:00', '16:00', '17:00', '18:00', '19:00', '20:00', '21:00', '22:00'];
		var html = '<header class="pl-top"><a data-act="atras" href="#carreras" class="pl-btn pl-btn--link">‹ Volver</a><h1 class="pl-h1">Mis zonas</h1></header><main class="pl-main"><p class="pl-muted" style="margin:0">Marca dónde te gusta repartir. Si no marcas ninguna, te suenan todas.</p>';
		// Fichas pequeñas en dos columnas (15 tarjetas grandes eran demasiado largas).
		html += '<div class="pl-zonas">' + (dp.todas || []).map(function (z) {
			return '<label class="pl-zona"><input type="checkbox" data-zona value="' + esc(z) + '"' + ((dp.zonas || []).indexOf(z) !== -1 ? ' checked' : '') + '> ' + esc(z) + '</label>';
		}).join('') + '</div>';
		html += '<label class="pl-opt"><span><input type="checkbox" id="pl-solo"' + (dp.solo ? ' checked' : '') + '> Solo carreras de mis zonas</span></label>';
		html += '<h2 class="pl-h2">Me desconecto solo a las</h2><select id="pl-hasta" class="pl-field">' + horas.map(function (h) {
			return '<option value="' + h + '"' + (h === (dp.hasta || '') ? ' selected' : '') + '>' + (h ? h : 'Nunca (me desconecto yo)') + '</option>';
		}).join('') + '</select>';
		html += '<button type="button" class="pl-btn pl-btn--primary pl-btn--block' + (state.busy === 'disp' ? ' pl-btn--busy' : '') + '" data-act="ajustes-guardar">Guardar</button></main>';
		return html + nav('carreras');
	}
	function nativeDisp(dp) {
		if (!NATIVE || !dp || !NATIVE.setAvailable) { return; }
		try { NATIVE.setAvailable(!!dp.on, Number(dp.until || 0)); } catch (e) {}
	}
	function dispSave(body, done) {
		if (state.busy) { return; }
		state.busy = 'disp'; render();
		api('disponible', body).then(function (res) {
			state.busy = '';
			if (res.status !== 200 || !res.data.ok) { throw new Error('disp'); }
			state.hoy.disp = res.data.disp;
			nativeDisp(res.data.disp);
			if (done) { done(res.data.disp); }
			render();
		}).catch(function () { state.busy = ''; render(); showToast('Sin señal: prueba otra vez.'); });
	}

	// Botón de la oferta según lo que está pasando: anotado en la ventana (cuenta atrás), esperando a que salga, cogiéndola.
	function cojoButton(o, i, busy) {
		var p = state.pending && String(state.pending.id) === String(o.id) ? state.pending : null;
		var label = p ? pendingText(p) : ((state.notYet && String(state.notYet.id) === String(o.id)) ? 'Sale en unos segundos…' : (busy ? 'Cogiéndola…' : 'La cojo'));
		return '<button type="button" class="pl-btn pl-btn--block ' + (i === 0 ? 'pl-btn--primary' : 'pl-btn--secondary') + (busy ? ' pl-btn--busy' : '') + '" data-act="cojo" data-id="' + o.id + '"' + (p ? ' aria-live="polite"' : '') + '>' + esc(label) + '</button>';
	}
	// 11-dic: plazo claro. El servidor manda «antes de las 4:00 p. m.» o «mañana antes de las 4:00 p. m. (…)».
	function deadlinePlain(t) { return /mañana/i.test(String(t || '')) ? 'mañana antes de las 4:00 p. m.' : 'hoy antes de las 4:00 p. m.'; }
	// 11-dic (iPhone): Safari solo deja avisos si Pa'llá está en la pantalla de inicio (iOS 16.4+). Aviso pequeño, solo en
	// Safari de iPhone/iPad y solo si no está ya instalada. Se puede cerrar y no vuelve en 7 días.
	function iosSafari() {
		var ua = navigator.userAgent || '';
		var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
		return ios && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
	}
	function installed() { return (window.navigator.standalone === true) || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches); }
	function iosHint() {
		if (P || NATIVE || !iosSafari() || installed()) { return ''; }
		var hidden = Number(store.get(PFX + 'ios-hint') || 0);
		if (hidden && Date.now() - hidden < 7 * 86400000) { return ''; }
		return '<div class="pl-note pl-ios-hint" role="note"><div>📲 <b>Añadir a pantalla de inicio</b><br>Toca <b>Compartir</b> (el cuadrado con la flecha hacia arriba) y luego <b>«Añadir a pantalla de inicio»</b>. Así Pa\'llá abre como app y te puede avisar de carreras nuevas.</div><button type="button" class="pl-btn pl-btn--link" style="padding:0 4px;min-height:0" data-act="ios-hint-cerrar" aria-label="Cerrar">✕</button></div>';
	}
	// 11-dic: avisos con la app cerrada o en segundo plano. Antes no se ofrecían en Carreras (solo en Ayuda si ya estaban).
	// En iPhone solo funcionan con Pa'llá en la pantalla de inicio: ahí lo explica el aviso de iPhone.
	function pushHomeCard() {
		if (NATIVE || P || pushState() !== 'off' || store.get(PFX + 'push-no') === '1') { return ''; }
		if (iosSafari() && !installed()) { return ''; }
		return '<div class="pl-note pl-push-offer"><div>🔔 <b>Avisos de carreras nuevas</b><br><small class="pl-muted">Suena aunque tengas Pa\'llá cerrada o en segundo plano.</small><div style="display:flex;gap:8px;margin-top:8px"><button type="button" class="pl-btn pl-btn--primary" data-act="push-on">Activar avisos</button><button type="button" class="pl-btn pl-btn--link" data-act="push-no">Ahora no</button></div></div></div>';
	}
	// ------------------------------------------------------------ 3.14.197: inicio del mensajero con mapa (como la app del Chofer)
	// Mapa a pantalla completa con tu ubicación, arriba lo ganado hoy y Disponible, abajo la hoja: esperando, o la carrera
	// nueva con «Aceptar» (= «La cojo», el mismo claim de siempre) y «Rechazar» (solo la esconde en este teléfono).
	var hmap = { box: null, watch: null, me: null, on: false };
	function homeOffers() {
		if (state.offline || navigator.onLine === false) { return []; }
		var list = (state.hoy && state.hoy.ofertas) || [], skip = state.skip || {};
		var pend = state.pending || state.notYet;
		return list.filter(function (o) { return !skip[o.id] || (pend && String(pend.id) === String(o.id)); });
	}
	function storePoint() { return C.storeGeo && C.storeGeo.length === 2 ? C.storeGeo : [23.1143, -82.39774]; }
	function earnedPill() {
		var d = (state.hoy && state.hoy.dinero) || {};
		return '<a class="pl-mh-pill pl-mh-earn" href="#dinero" aria-label="Mi dinero de hoy"><small>Hoy</small><b>' + esc(d.earnedText || '0') + '</b><small>CUP</small></a>';
	}
	function dispPill() {
		var dp = state.hoy && state.hoy.disp;
		if (!dp) { return ''; }
		return '<button type="button" class="pl-mh-pill pl-mh-disp' + (dp.on ? ' is-on' : '') + (state.busy === 'disp' ? ' is-busy' : '') + '" data-act="' + (dp.on ? 'hoja-inicio' : 'disp-on') + '" aria-pressed="' + (dp.on ? 'true' : 'false') + '"><i aria-hidden="true"></i>' + (dp.on ? 'Disponible' : 'No disponible') + '</button>';
	}
	function offerCard(o) {
		var busy = state.busy === 'cojo-' + o.id;
		var p = state.pending && String(state.pending.id) === String(o.id) ? state.pending : null;
		var ny = state.notYet && String(state.notYet.id) === String(o.id);
		var items = o.items && o.items.length ? (o.items.length > 1 ? o.items[0] + ' y ' + (o.items.length - 1) + ' más' : o.items[0]) : '';
		var label = p ? pendingText(p) : (ny ? 'Sale en unos segundos…' : (busy ? 'Cogiéndola…' : 'Aceptar'));
		var estado = p ? '<div class="pl-mh-state" aria-live="polite">⏳ ' + esc(pendingText(p)) + '</div>' : (ny ? '<div class="pl-mh-state" aria-live="polite">⏳ Sale en unos segundos…</div>' : '');
		var h = '<div class="pl-mh-offer" data-oferta="' + o.id + '">'
			+ '<div class="pl-mh-row"><div><div class="pl-mh-kicker">🛵 Carrera nueva #' + esc(o.number) + '</div><div class="pl-mh-fee">' + esc(o.feeText) + '<small> ganas</small></div></div>'
			+ (p ? '<span class="pl-mh-count is-live" aria-hidden="true"><b>' + pendingLeft(p) + '</b><small>s</small></span>' : '') + '</div>'
			+ '<div class="pl-mh-od"><span class="pl-mh-dot"></span><b>Recoges en ' + esc(o.from || 'Casa Viva') + '</b>'
			+ '<span class="pl-mh-dot pl-mh-dot--d"></span><b>Entregas en ' + esc(o.zone || '') + '</b><small>' + esc(o.when || 'lo antes posible') + (items ? ' · ' + esc(items) : '') + '</small></div>'
			+ '<div class="pl-mh-meta">Cobras <b>' + esc(o.collect) + '</b>' + (o.change ? ' · vuelto ' + esc(o.change) : '') + (o.assembly ? ' · 🔧 armar' : '') + '</div>'
			+ estado
			+ '<div class="pl-mh-btns"><button type="button" class="pl-mh-no" data-act="rechazar" data-id="' + o.id + '"' + (p || ny ? ' disabled' : '') + '>Rechazar</button>'
			+ '<button type="button" class="pl-mh-si' + (busy || p || ny ? ' is-wait' : '') + '" data-act="cojo" data-id="' + o.id + '"' + (p ? ' disabled aria-live="polite"' : '') + '>' + esc(label) + '</button></div></div>';
		return h;
	}
	function screenMapa() {
		var h = state.hoy, dp = h.disp || {};
		var sheet = '', extra = '';
		if (state.sim) { return simScreen(); }
		var offers = homeOffers();
		var res = state.result && Date.now() - state.result.at < 12000 ? state.result : null;
		if (res) { sheet += '<div class="pl-mh-result' + (res.kind === 'won' ? ' is-won' : '') + '" role="status">' + esc(res.text) + '</div>'; }
		if (!dp.on && h.disp) {
			sheet += '<div class="pl-mh-idle"><div class="pl-mh-title">Estás desconectado</div><div class="pl-muted">No te llegan carreras.</div></div>'
				+ '<button type="button" class="pl-btn pl-btn--primary pl-btn--block pl-mh-big" data-act="disp-on">Conectarme</button>';
		} else if (offers.length) {
			sheet += offerCard(offers[0]);
			if (offers.length > 1) { sheet += '<div class="pl-mh-more-n">+' + (offers.length - 1) + ' más libre' + (offers.length > 2 ? 's' : '') + '</div>'; }
		} else {
			sheet += '<div class="pl-mh-idle"><div class="pl-mh-title"><span class="pl-mh-live" aria-hidden="true"></span>Esperando carreras</div><div class="pl-muted">Te avisamos con un sonido cuando salga una.</div></div>';
			if (!NATIVE) { sheet += soundCard(); }
		}
		// 12-dic (Pedri no veía sus carreras hasta tocar «Disponible»): con la hoja cerrada, una línea a la vista.
		if (h.carreras.length && !state.hojaInicio) { sheet += '<button type="button" class="pl-btn pl-btn--secondary pl-btn--block" data-act="hoja-inicio">🛵 Mis carreras (' + h.carreras.length + ') · Ver</button>'; }
		var d = h.dinero || {};
		// 3.14.198: lo que no se puede olvidar va a la vista (sin abrir la hoja): el efectivo para la tienda y los avisos.
		if (d.pendingText) { sheet = '<a class="pl-mh-cash" href="#dinero"><span>💵 Efectivo para la tienda<small>Llévalo ' + deadlinePlain(d.deadline) + '</small></span><b>' + esc(d.pendingText) + '</b></a>' + sheet; }
		if (!offers.length) { sheet += iosHint() + pushHomeCard(); }
		(h.pases || []).forEach(function (x) {
			sheet += '<article class="pl-card pl-card--brand"><div class="pl-row" style="align-items:center"><span class="pl-strong">🔁 ' + esc(x.from) + ' te pasa #' + esc(x.number) + '</span></div>'
				+ '<div class="pl-muted">' + esc([x.zone, x.when, x.feeText].filter(Boolean).join(' · ')) + '</div>'
				+ '<div class="pl-grid2"><button type="button" class="pl-btn pl-btn--primary" data-act="pase-si" data-id="' + x.id + '">La acepto</button><button type="button" class="pl-btn pl-btn--secondary" data-act="pase-no" data-id="' + x.id + '">No puedo</button></div></article>';
		});
		if (h.carreras.length) {
			extra += '<div class="pl-mh-kicker">Mis carreras</div>';
			h.carreras.forEach(function (c) {
				extra += '<a class="pl-card pl-card--tap" style="text-decoration:none;color:inherit" href="#carrera/' + c.id + '"><div class="pl-row" style="align-items:center"><span class="pl-strong">#' + esc(c.number) + ' · ' + esc(c.customer.zone) + '</span>' + stageBadge(c) + '</div></a>';
			});
		}
		if (h.triciclub && h.triciclub.url && h.triciclub.estado === 'aprobado') { extra += '<a class="pl-btn pl-btn--secondary pl-btn--block" style="text-decoration:none" href="/palla/chofer/?modo=chofer">🛺 Viajes en triciclo y mis precios</a>'; }
		extra += '<a class="pl-btn pl-btn--secondary pl-btn--block" style="text-decoration:none" href="#ajustes">Mis zonas y horario</a>';
		if (dp.on) { extra += '<button type="button" class="pl-btn pl-btn--secondary pl-btn--block' + (state.busy === 'disp' ? ' pl-btn--busy' : '') + '" data-act="disp-off">Desconectarme</button>'; }
		var nav3 = '<nav class="pl-mh-nav" aria-label="Menú"><a href="#carreras" aria-current="page">Carreras</a><a href="#dinero">Mi dinero' + (d.pendingText ? ' •' : '') + '</a><a href="#ayuda">Ayuda</a></nav>';
		return '<div class="pl-fm pl-mh"><div class="pl-fm-map" data-mapa-inicio></div>'
			+ '<div class="pl-mh-top">' + earnedPill() + dispPill() + '</div>'
			+ (P ? '' : '')
			+ '<section class="pl-fm-sheet pl-mh-sheet' + (state.hojaInicio ? ' is-open' : '') + '">'
			+ '<button type="button" class="pl-fm-center" data-act="centrar-inicio" aria-label="Centrar en mí">🎯</button>'
			+ '<button type="button" class="pl-fm-handle" data-act="hoja-inicio" aria-label="Más opciones"></button>'
			+ offlineBar() + sheet
			+ (h.tester || P ? '<button type="button" class="pl-mh-probar" data-act="sim-start">🧪 Probar una carrera</button>' : '')
			+ '<div class="pl-fm-more pl-mh-extra">' + extra + '</div>' + nav3 + '</section></div>';
	}
	function mountHomeMap() {
		var ph = app.querySelector('[data-mapa-inicio]');
		if (!ph) { hmap.on = false; if (hmap.watch !== null && navigator.geolocation && !hmap.keep) { navigator.geolocation.clearWatch(hmap.watch); hmap.watch = null; } return; }
		hmap.on = true;
		if (!hmap.box) { hmap.box = document.createElement('div'); hmap.box.style.cssText = 'position:absolute;inset:0;width:100%;height:100%'; }
		ph.appendChild(hmap.box);
		if (P && !hmap.me) { hmap.me = [23.1085, -82.4045]; } // práctica: ubicación de ejemplo, sin pedir GPS
		if (hmap.watch === null && navigator.geolocation && !P) {
			hmap.watch = navigator.geolocation.watchPosition(function (p) { hmap.me = [p.coords.latitude, p.coords.longitude]; drawHomeMap(); }, function (err) {
				// 12-dic (Pedri: «me sale buscando ubicación pero no me la muestra»): antes no decía nada.
				if (!hmap.me && !hmap.warned) { hmap.warned = true; showToast(err && err.code === 1 ? 'Pa\'llá no ve tu ubicación. Actívala en los ajustes del móvil (Ubicación → Mientras uso la app).' : 'Todavía no hay señal de GPS. Sal a cielo abierto un momento.'); }
			}, { enableHighAccuracy: true, maximumAge: 15000, timeout: 20000 });
		}
		drawHomeMap();
	}
	function drawHomeMap() {
		if (!hmap.on || !hmap.box) { return; }
		var offers = state.hoy && !state.sim ? homeOffers() : (state.sim && state.sim.step !== 'idle' ? [1] : []);
		var to = offers.length ? storePoint() : null; // con carrera nueva: se ve la tienda donde se recoge
		mapaJs().then(function () { return window.PallaMapa.mensajero(hmap.box, hmap.me, to, 'tienda', miVehiculo()); }).catch(function () {});
	}

	// ---------- 3.14.197: «Probar una carrera» (solo testers). Todo en este teléfono: no llama al servidor, no crea
	// pedidos, no publica en el grupo, no manda avisos, no toca dinero ni puntuación y no guarda nada.
	var SIM_OFFER = { number: 'PRUEBA', from: 'Casa Viva · Nuevo Vedado', zone: 'Siboney, Playa', feeText: '2.800 CUP', collect: '44 USD', items: '4× Cojín decorativo', when: 'hoy · por la tarde' };
	function simSet(step, extra) { state.sim = Object.assign({ step: step, t0: Date.now() }, extra || {}); render(); }
	function simClearTimers() { var s = state.sim; if (s) { clearTimeout(s.timer); clearInterval(s.tick); } }
	function simStart() { simClearTimers(); state.sim = { step: 'offer', t0: Date.now(), lose: false }; var so = state.sim; so.tick = setInterval(function () { if (state.sim === so && so.step === 'offer') { render(); } else { clearInterval(so.tick); } }, 500); try { honk(); } catch (e) {} try { if (navigator.vibrate) { navigator.vibrate([600, 150, 600]); } } catch (e2) {} render(); }
	function simAccept(lose) {
		simClearTimers();
		var s = state.sim = { step: 'pending', t0: Date.now(), endsAt: Date.now() + 10000, lose: !!lose };
		s.tick = setInterval(function () { if (state.sim === s && s.step === 'pending') { render(); } }, 500);
		s.timer = setTimeout(function () {
			clearInterval(s.tick);
			if (state.sim !== s) { return; }
			simSet(s.lose ? 'lost' : 'won');
		}, 10000);
		render();
	}
	function simLeft(s) { return Math.max(0, Math.ceil((s.endsAt - Date.now()) / 1000)); }
	function simScreen() {
		var s = state.sim, o = SIM_OFFER, body = '', banner = '<div class="pl-sim-banner">🧪 PRUEBA · nada es real</div>';
		var head = '<div class="pl-mh-row"><div><div class="pl-mh-kicker">🛵 Carrera nueva #' + o.number + '</div><div class="pl-mh-fee">' + o.feeText + '<small> ganas</small></div></div>';
		var od = '<div class="pl-mh-od"><span class="pl-mh-dot"></span><b>Recoges en ' + o.from + '</b><span class="pl-mh-dot pl-mh-dot--d"></span><b>Entregas en ' + o.zone + '</b><small>' + o.when + ' · ' + o.items + '</small></div>'
			+ '<div class="pl-mh-meta">Cobras <b>' + o.collect + '</b></div>';
		if (s.step === 'offer') {
			var left = Math.max(0, 10 - Math.floor((Date.now() - s.t0) / 1000));
			body = head + '<span class="pl-mh-count"><b>' + left + '</b><small>s</small></span></div>' + od
				+ '<div class="pl-mh-btns"><button type="button" class="pl-mh-no" data-act="sim-end">Rechazar</button><button type="button" class="pl-mh-si" data-act="sim-accept">Aceptar</button></div>'
				+ '<button type="button" class="pl-btn pl-btn--link pl-btn--block" data-act="sim-lose">Ver si la coge otro</button>';
		} else if (s.step === 'pending') {
			var l = simLeft(s);
			body = head + '<span class="pl-mh-count is-live"><b>' + l + '</b><small>s</small></span></div>' + od
				+ '<div class="pl-mh-state" aria-live="polite">⏳ ' + (l > 0 ? 'Anotado, se decide en ' + l + ' s' : 'Anotado, decidiendo…') + '</div>'
				+ '<div class="pl-mh-btns"><button type="button" class="pl-mh-si is-wait" disabled>' + esc(l > 0 ? 'Anotado, se decide en ' + l + ' s' : 'Anotado, decidiendo…') + '</button></div>';
		} else if (s.step === 'won') {
			body = '<div class="pl-mh-result is-won">🎉 ¡Es tuya!</div>'
				+ '<div class="pl-sim-vale"><div class="pl-mh-kicker">Vale #' + o.number + ' · vista previa</div><b>' + o.items + '</b><div>🏠 Cliente de prueba · Calle 15 e/ 180 y 182, Siboney</div><div>💵 Cobras ' + o.collect + ' · tu mensajería ' + o.feeText + '</div><div class="pl-muted">Así te llega el vale por WhatsApp.</div></div>'
				+ '<button type="button" class="pl-btn pl-btn--primary pl-btn--block pl-mh-big" data-act="sim-pickup">Ir a recoger a la tienda</button>';
		} else if (s.step === 'pickup') {
			body = '<div class="pl-mh-kicker">Ve a recoger</div><div class="pl-mh-title">🏪 ' + o.from + '</div>' + od.replace(/^<div class="pl-mh-od"><span class="pl-mh-dot"><\/span><b>[^<]*<\/b>/, '<div class="pl-mh-od">')
				+ '<button type="button" class="pl-btn pl-btn--primary pl-btn--block pl-mh-big" data-act="sim-route">Recogí ' + o.number + '</button>';
		} else if (s.step === 'route') {
			body = '<div class="pl-mh-kicker">Lleva al cliente</div><div class="pl-mh-title">🏠 ' + o.zone + '</div><div class="pl-mh-meta">Cobras <b>' + o.collect + '</b></div>'
				+ '<button type="button" class="pl-btn pl-btn--primary pl-btn--block pl-mh-big" data-act="sim-done">Entregado</button>';
		} else if (s.step === 'done') {
			body = '<div class="pl-mh-result is-won">✅ Entregado #' + o.number + '</div><div class="pl-muted">Ganaste ' + o.feeText + ' (de prueba). Lleva el efectivo a la tienda antes de las 4:00 p. m.</div>'
				+ '<div class="pl-mh-btns"><button type="button" class="pl-mh-no" data-act="sim-end">Salir</button><button type="button" class="pl-mh-si" data-act="sim-start">Repetir</button></div>';
		} else if (s.step === 'lost') {
			body = '<div class="pl-mh-result">Ya la cogió Pedri</div><div class="pl-muted">Quedas de reserva por si Pedri no puede. No tienes que hacer nada.</div>'
				+ '<div class="pl-mh-btns"><button type="button" class="pl-mh-no" data-act="sim-end">Salir</button><button type="button" class="pl-mh-si" data-act="sim-start">Repetir</button></div>';
		}
		return '<div class="pl-fm pl-mh"><div class="pl-fm-map" data-mapa-inicio></div>' + banner
			+ '<div class="pl-mh-top">' + earnedPill() + '<button type="button" class="pl-mh-pill" data-act="sim-end">Salir de la prueba</button></div>'
			+ '<section class="pl-fm-sheet pl-mh-sheet is-open">' + body + '</section></div>';
	}

	function screenCarreras() {
		return screenMapa();
	}

	function wordFor(c) {
		// Ya pagado: «Entregado N» a secas. Con cifra: la del vale. Sin tasa: «cantidad» (la escribe él).
		var m = c.money || {};
		var amount = m.prepaid ? '' : (!m.after && m.chargeShort && /\d/.test(m.chargeShort) ? ' ' + m.chargeShort.split(' + ')[0].toLowerCase() : ' cantidad');
		return { recogi: 'Recogí ' + c.number, entregado: 'Entregado ' + c.number + amount, problema: 'Problema ' + c.number + ' no estaba', suelto: 'No puedo ' + c.number };
	}

	// 3.14.99: el mapa vive en un div propio que se vuelve a colocar tras cada redibujo (no parpadea ni se recarga), y el
	// GPS solo se usa mientras está abierta la carrera.
	var cmap = { box: null, watch: null, me: null, id: null, text: '', loading: null };
	function mapaJs() {
		if (window.PallaMapa) { return Promise.resolve(); }
		if (cmap.loading) { return cmap.loading; }
		var src = C.mapaUrl || ((document.querySelector('script[src*="palla/app.js"]') || {}).src || '').replace(/app.js.*$/, 'mapa.js');
		cmap.loading = new Promise(function (ok, fail) { var s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = function () { cmap.loading = null; fail(new Error('mapa')); }; document.head.appendChild(s); });
		return cmap.loading;
	}
	function mountCarreraMap() {
		var ph = app.querySelector('[data-mapa-carrera]'), r = route(), c = ph ? findCarrera(r.id) : null;
		if (!ph || !c) { if (cmap.watch !== null && navigator.geolocation) { navigator.geolocation.clearWatch(cmap.watch); } cmap.watch = null; return; }
		if (!cmap.box || cmap.id !== c.id) { cmap.box = document.createElement('div'); cmap.box.style.cssText = 'position:absolute;inset:0;width:100%;height:100%'; cmap.id = c.id; cmap.text = ''; state.hoja = false; }
		ph.appendChild(cmap.box);
		if (cmap.watch === null && navigator.geolocation && !P) {
			cmap.watch = navigator.geolocation.watchPosition(function (p) { cmap.denied = false; cmap.me = [p.coords.latitude, p.coords.longitude]; drawCarreraMap(); }, function (err) {
				// 12-dic (Pedri): «Buscando tu ubicación…» para siempre cuando el teléfono no la daba; ahora dice por qué.
				if (cmap.me) { return; }
				cmap.denied = !!(err && err.code === 1);
				var el = app.querySelector('[data-mapa-texto]');
				if (el) { el.textContent = cmap.denied ? 'Activa la ubicación para Pa\'llá en los ajustes del móvil' : 'Sin señal de GPS todavía. Sal a cielo abierto o usa «Navegar».'; }
			}, { enableHighAccuracy: true, maximumAge: 15000, timeout: 20000 });
		}
		drawCarreraMap();
	}
	function drawCarreraMap() {
		var c = findCarrera(cmap.id); if (!c || !cmap.box) { return; }
		var kind = c.stage === 'pickup' ? 'tienda' : 'casa';
		var to = kind === 'tienda' ? (C.storeGeo && C.storeGeo.length === 2 ? C.storeGeo : [23.1143, -82.39774]) : (c.dest || null);
		mapaJs().then(function () { return window.PallaMapa.mensajero(cmap.box, cmap.me, to, kind, miVehiculo()); }).then(function (txt) {
			cmap.text = txt || ''; var el = app.querySelector('[data-mapa-texto]'); if (el) { el.textContent = cmap.text; }
		}).catch(function () { var el = app.querySelector('[data-mapa-texto]'); if (el) { el.textContent = 'El mapa no cargó ahora (¿señal?). Usa «Ir».'; } });
	}

	// ------------------------------------------------------------ Seguimiento en vivo (seguimiento-vivo-1712, S1–S7)
	// Un solo mapa (vivo.js) en un div que se vuelve a colocar tras cada redibujo. Las cifras se cambian en su sitio
	// (sin repintar) en cada posición: minutos de OSRM en rango, km y el % del tramo (vuelve a 0 en el 2.º tramo).
	var vmap = { box: null, ctrl: null, ctrlP: null, key: '', etapa: '', watch: null, me: null, rumbo: null, sim: null, simT: 0, falta: {}, hecho: {}, calc: null, sello: 0 };
	function storeGeo() { return C.storeGeo && C.storeGeo.length === 2 ? C.storeGeo : [23.1143, -82.39774]; }
	function vivoStop() {
		if (vmap.watch !== null && navigator.geolocation) { navigator.geolocation.clearWatch(vmap.watch); }
		vmap.watch = null;
		if (vmap.simT) { clearInterval(vmap.simT); vmap.simT = 0; }
	}
	function vivoPanel() {
		var panel = app.querySelector('[data-pv-panel]'), esc2 = app.querySelector('.pv-escena');
		if (panel && esc2) { esc2.style.setProperty('--pv-panel', panel.offsetHeight + 'px'); }
		return panel;
	}
	function vivoEtapa(c) { return c.stage === 'route' ? (c.arrived ? 'llegaste' : 'cliente') : (c.enTienda ? 'entienda' : 'tienda'); }
	function mountVivo(r) {
		var ph = app.querySelector('[data-pv-app-mapa]');
		if (!ph || !window.PallaVivo) { vivoStop(); return; }
		var tipoEl = app.querySelector('[data-pv-tipo]'), tipo = tipoEl ? tipoEl.getAttribute('data-pv-tipo') : '';
		var c = tipo === 'oferta' ? null : findCarrera(r.id);
		var o = tipo === 'oferta' ? (homeOffers()[0] || null) : null;
		var key = c ? 'c' + c.id : 'o' + (o ? o.id : '');
		if (!vmap.box) { vmap.box = document.createElement('div'); vmap.box.style.cssText = 'position:absolute;inset:0;width:100%;height:100%'; }
		if (vmap.key !== key) { vmap.key = key; vmap.etapa = ''; }
		ph.appendChild(vmap.box);
		vivoPanel();
		if (!vmap.ctrlP) {
			vmap.ctrlP = window.PallaVivo.mapa(vmap.box, {
				pad: function () { var p = vivoPanel(); return { top: 76, bottom: (p ? p.offsetHeight : 200) + 28, left: 44, right: 44 }; },
				mov: 4500
			}).then(function (ctl) { vmap.ctrl = ctl; vivoTick(); return ctl; }).catch(function () { vmap.ctrlP = null; });
		} else if (vmap.ctrl) { vmap.ctrl.resize(); }
		if (c && !P && vmap.watch === null && navigator.geolocation) {
			vmap.watch = navigator.geolocation.watchPosition(function (p) {
				if (p.coords.accuracy > 200) { return; }
				vmap.me = [p.coords.latitude, p.coords.longitude];
				vmap.rumbo = p.coords.heading != null && !isNaN(p.coords.heading) && (p.coords.speed || 0) > 1 ? p.coords.heading : null;
				vivoTick();
			}, function () {}, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 });
		}
		if (c && P && !vmap.simT) { vmap.simT = setInterval(simPaso, 5000); }
		if (!c) { vivoStop(); }
		vivoTick();
	}
	// Modo práctica: el GPS es de mentira; la moto avanza por la ruta unos 90 m cada 5 s.
	function simPaso() {
		var r = route(), c = findCarrera(r.id);
		if (!c || !vmap.sim) { return; }
		var f = vmap.falta[c.id];
		if (f && f.length > 1) {
			var V = window.PallaVivo, left = 90, at = vmap.sim;
			for (var i = 1; i < f.length && left > 0; i++) {
				var d = V.dist(at, f[i]);
				if (d <= left) { left -= d; at = f[i]; } else { var k = left / d; at = [at[0] + (f[i][0] - at[0]) * k, at[1] + (f[i][1] - at[1]) * k]; left = 0; }
			}
			vmap.sim = at;
		}
		vivoTick();
	}
	function vivoPoner(v) { // cambia las cifras en su sitio
		var q = function (s) { return app.querySelector(s); };
		var mi = q('[data-pv-min]'), k = q('[data-pv-km]'), pc = q('[data-pv-pct]'), ri = q('[data-pv-riel]');
		if (mi && v.min) { mi.textContent = v.min; }
		if (k) { k.textContent = v.km || ''; }
		if (pc && v.pct != null) { pc.textContent = v.pct + ' %'; }
		if (ri && v.pct != null) { ri.style.transform = 'scaleX(' + (v.pct / 100) + ')'; }
	}
	function vivoTick() {
		var V = window.PallaVivo;
		if (!V || !vmap.ctrl) { return; }
		var r = route(), sello = ++vmap.sello, tienda = storeGeo();
		var tipoEl = app.querySelector('[data-pv-tipo]'), tipo = tipoEl ? tipoEl.getAttribute('data-pv-tipo') : '';
		if (!tipo) { return; }
		var offline = !!(state.offline || navigator.onLine === false);
		if (tipo === 'oferta') {
			var o = homeOffers()[0];
			if (!o) { return; }
			var dest = o.dest && o.dest.length === 2 ? o.dest : null;
			var nuevo = vmap.etapa !== 'oferta' + o.id; vmap.etapa = 'oferta' + o.id;
			vmap.ctrl.pintar({ tienda: tienda, cliente: dest, enfocar: [tienda, dest], nuevoEncuadre: nuevo });
			if (dest) {
				V.tramo('of' + o.id, 'cycling').calc(null, tienda, dest).then(function (res) {
					if (sello !== vmap.sello || !res) { return; }
					vmap.ctrl.pintar({ tienda: tienda, cliente: dest, falta: res.falta, enfocar: [tienda, dest] });
				});
			}
			return;
		}
		var c = findCarrera(r.id);
		if (!c) { return; }
		var etapa = vivoEtapa(c), cliente = c.dest && c.dest.length === 2 ? c.dest : null;
		if (P && !vmap.sim) { vmap.sim = c.stage === 'route' ? tienda.slice() : [tienda[0] - 0.0105, tienda[1] - 0.0112]; }
		if (P && c.stage === 'route' && vmap.simStage === 'pickup') { vmap.sim = tienda.slice(); }
		vmap.simStage = c.stage;
		if (P && etapa === 'entienda' && window.PallaVivo.dist(vmap.sim, tienda) > 40) { vmap.sim = [tienda[0] - 0.0002, tienda[1] - 0.0003]; } // práctica: ya está en la puerta
		if (P && etapa === 'llegaste' && cliente && window.PallaVivo.dist(vmap.sim, cliente) > 60) { vmap.sim = [cliente[0] - 0.0003, cliente[1] - 0.0002]; }
		var veh = P ? vmap.sim : vmap.me;
		var nuevo2 = vmap.etapa !== etapa; vmap.etapa = etapa;
		var base = { veh: veh, vehiculo: miVehiculo(), rumbo: P ? null : vmap.rumbo, tienda: tienda, nuevoEncuadre: nuevo2 }; // vehiculo: iconos-1712
		if (etapa === 'entienda' || etapa === 'llegaste') {
			base.cliente = etapa === 'llegaste' ? cliente : null;
			base.hecho = vmap.hecho[c.id] || null;
			base.enfocar = etapa === 'llegaste' ? [veh || cliente, cliente] : [veh || tienda, tienda];
			vmap.ctrl.pintar(base);
			vivoPoner({ pct: 100 });
			return;
		}
		var tramoId = etapa === 'tienda' ? 'tienda' : 'cliente';
		var to = etapa === 'tienda' ? tienda : cliente;
		var from = tienda;
		if (etapa === 'tienda') { // inicio del 1.er tramo: dónde estaba al empezar (se guarda en el móvil)
			var ok = 'palla.vivo.o.' + c.id;
			try { from = JSON.parse(store.get(ok) || 'null'); } catch (e) { from = null; }
			if (!from && veh) { from = veh.slice(); store.set(ok, JSON.stringify(from)); }
		}
		base.cliente = etapa === 'cliente' ? cliente : null;
		base.enfocar = [veh, to || tienda];
		if (!to) { vmap.ctrl.pintar(base); vivoPoner({ min: '—', km: '', pct: 0 }); return; }
		if (!veh && !from) { vmap.ctrl.pintar(base); return; }
		V.tramo(c.id + ':' + tramoId, 'cycling').calc(veh, from, to).then(function (res) {
			if (sello !== vmap.sello || !res) { if (!res) { vmap.ctrl.pintar(base); } return; }
			var v = { min: V.rango(res.s, res.aprox, 'cycling'), km: V.km(res.m), pct: res.pct };
			state.vivo = state.vivo || {}; state.vivo[c.id] = v;
			vmap.calc = { order: c.id, pct: res.pct, eta: Math.max(1, Math.round(res.s / 60)), tramo: tramoId, at: Date.now() };
			vmap.falta[c.id] = res.falta; vmap.hecho[c.id] = res.hecho && res.hecho.length > 1 ? res.hecho : vmap.hecho[c.id];
			base.falta = res.falta;
			if (offline && res.hecho && res.hecho.length > 1) { base.perdido = res.hecho; base.origen = res.hecho[0]; } else { base.hecho = res.hecho; } // S6: lo de antes, punteado
			vmap.ctrl.pintar(base);
			vivoPoner(v);
		});
	}

	function screenCarrera(c) {
		var m = c.money || {}, cu = c.customer || {};
		var html = '<header class="pl-top pl-top--bar"><a class="pl-back" href="#carreras">‹ Carreras</a>' + stageBadge(c) + '</header>' + offlineBar('Sin conexión. Tu carrera sigue guardada.');
		html += '<main class="pl-main pl-main--pad-actions"><h1 class="pl-h1">#' + esc(c.number) + ' · ' + esc(cu.zone) + '</h1>';
		if (c.test) { html += '<div class="pl-test">PRUEBA · nada es real</div>'; }
		// 3.14.86 (Ernesto 30-oct: «quitar la hora del todo»): 3 pasos que se marcan solos — recogí · entregado · dinero en
		// la tienda — y la carrera se cierra cuando la tienda recibe el dinero (Mi dinero).
		var done = { recogi: c.stage !== 'pickup', entregado: c.stage === 'delivered' };
		var steps = [['recogi', 'Recogí'], ['entregado', 'Entregado'], ['dinero', 'Dinero']];
		var now = steps.filter(function (s) { return !done[s[0]]; })[0];
		html += '<ol class="pl-track">' + steps.map(function (s) { return '<li class="' + (done[s[0]] ? 'is-done' : (now && now[0] === s[0] ? 'is-now' : '')) + '">' + (done[s[0]] ? '✓ ' : '') + s[1] + '</li>'; }).join('') + '</ol>';
		var body = '';
		if (c.queued) { body += '<div class="pl-note">' + icon('sincronizar', 20) + '<div>Guardado. Se manda al volver la señal.</div></div>'; }
		if (c.pase) { body += '<div class="pl-note">🔁<div>Esperando que ' + esc(c.pase.toName) + ' la acepte. <button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="pase-cancelar" data-id="' + c.id + '">Cancelar</button></div></div>'; }
		if (c.stage === 'incident' && !c.queued) { body += '<div class="pl-alert pl-alert--warning">' + icon('aviso', 20) + '<div><b>Problema avisado</b>Espera lo que diga la tienda.</div></div>'; }
		// 3.14.195: el vale cambió con la carrera en curso (dirección, productos, día, pago…): lo nuevo ya está abajo.
		if (c.cambios && c.cambios.length && c.stage !== 'delivered') { var cb = c.cambios[c.cambios.length - 1]; body += '<div class="pl-alert pl-alert--warning">' + icon('aviso', 20) + '<div><b>✏️ El vale cambió</b>' + esc(cb.what) + '. Revisa abajo antes de seguir.</div></div>'; }
		if (c.stage === 'delivered' && m.after) { body += '<div class="pl-alert pl-alert--success">' + icon('bien', 20) + '<div><b>Entregado</b>' + esc(m.sentence || '') + '</div></div>'; }
		// Cliente: dónde, cuándo y los dos botones que importan (Llamar · Ir).
		body += '<section class="pl-card"><div class="pl-strong">' + esc(cu.name) + '</div><div>' + esc(cu.address || cu.zone) + '</div><div class="pl-muted">' + esc([cu.address ? cu.zone : '', cu.reference].filter(Boolean).join(' · ')) + '</div>';
		if (c.arrived) { body += '<div class="pl-strong">📍 Llegaste · ya lo saben</div>'; }
		else if (c.when) { body += '<div class="pl-muted">Pidió ' + esc(c.when) + '</div>'; }
		if (cu.note) { body += '<div class="pl-muted">📝 ' + esc(cu.note) + '</div>'; }
		body += '<div class="pl-grid2">' + (cu.phone ? '<a class="pl-btn pl-btn--secondary" href="tel:+' + esc(cu.phone) + '">' + icon('tel', 20) + 'Llamar</a>' : '<span class="pl-btn pl-btn--secondary" aria-disabled="true">Sin móvil</span>')
			+ (c.map || cu.address || cu.zone ? '<a class="pl-btn pl-btn--secondary" href="' + esc(goUrl(c)) + '" target="_blank" rel="noopener noreferrer">' + icon('mapa', 20) + (c.mapFrom === 'auto' ? 'Ir 📍 aprox.' : c.mapFrom ? 'Ir 📍' : 'Ir') + '</a>' : '<span class="pl-btn pl-btn--secondary" aria-disabled="true">Sin mapa</span>') + '</div>';
		if (cu.alt) { body += '<div class="pl-muted">Otro: <a href="tel:+' + esc(cu.alt) + '">' + esc(cu.altLabel) + '</a></div>'; }
		body += '</section>';
		// Paquete: qué llevas (y de dónde, si aún no lo recogió).
		var pack = c.items.length ? '<ul class="pl-items">' + c.items.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>' : '';
		if (c.stage === 'pickup') { pack += '<div class="pl-muted">' + esc(c.pickup.place + ' · ' + c.pickup.hours) + '</div>'; }
		if (c.pickup.suppliers && c.pickup.suppliers.length && c.stage === 'pickup') { pack += '<div class="pl-muted">Bajo pedido: pregunta en la tienda dónde se recoge.</div>'; }
		if (c.assembly) { pack += '<div class="pl-muted">🔧 Armado: <span class="pl-strong">' + esc(c.assembly) + '</span> (tuyo)</div>'; }
		if (pack) { body += '<section class="pl-card">' + pack + '</section>'; } // 29-oct: sin nada que decir, sin tarjeta vacía
		// 3.14.86 (Ernesto: «cobra lo que dice el vale; las averiguaciones las hace antes la gestora»): sin cifra, se avisa aquí.
		if (!m.after && cifraFalta(m) && ['pickup', 'route'].indexOf(c.stage) !== -1) { body += '<div class="pl-alert pl-alert--warning">' + icon('aviso', 20) + '<div><b>El vale no dice cuánto cobrar</b>Pregunta a la tienda antes de entregarlo.</div></div>'; }
		if (!m.after) {
			var small = function (t) { return String(t).length > 11 ? ' pl-amount--sm' : ''; };
			body += '<section class="pl-card"><div class="pl-money"><div><span class="pl-muted">Cobras</span><span class="pl-amount' + small(m.chargeShort) + '">' + esc(m.chargeShort) + '</span></div><div><span class="pl-muted">A la tienda</span><span class="pl-amount' + small(m.bring) + '">' + esc(m.bring) + '</span></div></div>'
				+ '<div class="pl-muted">Mensajería <span class="pl-strong">' + esc(m.feeText) + '</span>' + (m.changeText ? ' · vuelto <span class="pl-strong">' + esc(m.changeText) + '</span>' + (m.payWith ? ' (paga con ' + esc(m.payWith) + ')' : '') : '') + '</div></section>';
		} else if (m.feeText) {
			body += '<section class="pl-card"><div class="pl-muted">Mensajería <span class="pl-strong">' + esc(m.feeText) + '</span></div></section>';
		}
		html += body + '</main>';
		// Abajo: UN botón grande según el paso; lo demás, en una línea de enlaces.
		var b = function (a) { return state.busy === a + '-' + c.id ? ' pl-btn--busy' : ''; };
		var links = [];
		var acts = '';
		if (c.stage === 'pickup') { acts += '<button type="button" class="pl-btn pl-btn--primary pl-btn--lg pl-btn--block' + b('recogi') + '" data-act="recogi" data-id="' + c.id + '">' + icon('bien') + 'Recogí</button>'; }
		else if (c.stage === 'route') {
			// 3.14.71.2 / 3.14.86: «Llegué» pequeño y opcional: al cliente le suena «Tu mensajero llegó» en su seguimiento y
			// la gestora recibe el aviso (con el punto exacto del cliente se marca solo a 120 m).
			if (!c.arrived) { acts += '<div style="display:flex;justify-content:center"><button type="button" class="pl-btn pl-btn--pill' + b('llegue') + '" data-act="llegue" data-id="' + c.id + '">📍 Llegué</button></div>'; }
			// 3.14.86 (Ernesto: «quitar esa pantalla»): un toque cobra lo del vale; 5 s para deshacer por si fue sin querer.
			// 3.14.107 (Ernesto 1-nov, «como Uber»): DESLIZA para entregar (imposible sin querer; ya no hace falta deshacer).
			acts += '<div class="pl-swipe' + b('entregado') + '" data-swipe data-id="' + c.id + '" role="button" aria-label="Desliza para entregar"><span class="pl-swipe-label">Desliza para entregar' + (m.chargeShort && !cifraFalta(m) && !m.prepaid ? ' · ' + esc(m.chargeShort) : '') + '</span><span class="pl-swipe-knob">' + icon('bien', 22) + '</span></div>';
		}
		else if (c.stage === 'delivered') { acts += '<a class="pl-btn pl-btn--secondary pl-btn--lg pl-btn--block" href="#dinero">💵 Mi dinero</a>'; }
		// franja-defecto-1512 (Ernesto t270u/t271u): botón para elegir la franja de entrega con un toque. APAGADO por defecto (opción cvd_palla_boton_franja = no).
		if (C.botonFranja && ['pickup', 'route'].indexOf(c.stage) !== -1 && !c.eta && !c.queued) { acts += '<div style="display:flex;justify-content:center"><button type="button" class="pl-btn pl-btn--pill" data-act="franja-abrir" data-id="' + c.id + '">' + esc(C.franjaLabel || '🕒 Elegir hora') + '</button></div>'; }
		if (['pickup', 'route', 'delivered'].indexOf(c.stage) !== -1) { links.push('<a href="#problema/' + c.id + '">Problema</a>'); }
		if (c.stage === 'pickup') { links.push('<a href="#suelto/' + c.id + '">No puedo</a>'); }
		if (['pickup', 'route'].indexOf(c.stage) !== -1 && !c.pase && !c.queued) { links.push('<a href="#pasar/' + c.id + '">Pasar</a>'); }
		var linksHtml = links.length ? '<div class="pl-links">' + links.join('') + '</div>' : '';
		// 3.14.102 (Ernesto 30-oct, «el mapa protagonista, como Uber»): con la carrera abierta, mapa a pantalla completa.
		if (['pickup', 'route'].indexOf(c.stage) !== -1) { return fullMap(c, body, acts, linksHtml); }
		return html + '<div class="pl-actions">' + acts + linksHtml + '</div>';
	}

	// Mapa a pantalla completa con la tarjeta flotante abajo (sube al deslizarla): lo justo + el botón grande; el resto, arriba.
	function fullMap(c, body, acts, linksHtml) {
		// 3.14.103 (Ernesto 30-oct: «todo lo que no aporte valor se va»): en la tarjeta cerrada, solo minutos, adónde y el botón.
		var cu = c.customer || {}, m = c.money || {}, pickup = c.stage === 'pickup';
		var nav = pickup ? (C.storeMap || '#') : goUrl(c);
		var dest = pickup ? '🏪 ' + (((c.pickup && c.pickup.place) || 'Casa Viva').split(' · de ')[0]) : '🏠 ' + [cu.first || cu.name, cu.address || cu.zone].filter(Boolean).join(' · ');
		var info = ''; // lo que no puede quedar escondido
		if (c.queued) { info += '<div class="pl-fm-line">' + icon('sincronizar', 18) + 'Guardado: se manda al volver la señal</div>'; }
		if (c.pase) { info += '<div class="pl-fm-line">🔁 Esperando a ' + esc(c.pase.toName) + ' · <button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="pase-cancelar" data-id="' + c.id + '">Cancelar</button></div>'; }
		if (!m.after && cifraFalta(m)) { info += '<div class="pl-fm-line pl-fm-warn">⚠️ El vale no dice cuánto cobrar</div>'; }
		else {
			// una sola línea pequeña: cobro (al entregar) y vuelto
			var money = [];
			if (!pickup && !m.after && m.chargeShort) { money.push('Cobras <b>' + esc(m.chargeShort) + '</b>'); }
			if (m.changeText && !m.after) { money.push((pickup ? 'Coge ' : 'da ') + '<b>' + esc(m.changeText) + '</b> de vuelto'); }
			if (money.length) { info += '<div class="pl-fm-line">' + money.join(' · ') + '</div>'; }
		}
		// «Llegué»: botón redondo pequeño junto a «Llamar» (ya no ocupa una fila)
		var li = acts.indexOf('data-act="llegue"');
		if (li !== -1) { var ls = acts.lastIndexOf('<div', li), le = acts.indexOf('</div>', li) + 6; acts = acts.slice(0, ls) + acts.slice(le); }
		var llegue = !pickup ? (c.arrived ? '<span class="pl-fm-round pl-fm-round--on" aria-label="Llegaste">📍</span>' : '<button type="button" class="pl-fm-round" data-act="llegue" data-id="' + c.id + '" aria-label="Llegué">📍</button>') : '';
		return '<div class="pl-fm"><div class="pl-fm-map" data-mapa-carrera></div>'
			+ '<div class="pl-fm-top"><a class="pl-fm-back" href="#carreras" aria-label="Volver a Carreras">‹</a><div class="pl-fm-chip">#' + esc(c.number) + ' · ' + esc(cu.zone) + '</div><a class="pl-fm-nav" href="' + esc(nav) + '" target="_blank" rel="noopener noreferrer">' + icon('mapa', 18) + 'Navegar</a></div>'
			+ '<section class="pl-fm-sheet' + (state.hoja ? ' is-open' : '') + '" data-hoja>'
			+ '<button type="button" class="pl-fm-center" data-act="centrar" aria-label="Centrar en mí">🎯</button>'
			+ '<button type="button" class="pl-fm-handle" data-act="hoja" aria-label="' + (state.hoja ? 'Ver menos' : 'Ver más') + '"></button>'
			+ offlineBar('Sin señal: tu carrera sigue guardada.')
			+ '<div class="pl-fm-step">' + (pickup ? 'Paso 1 · Recoge en la tienda' : 'Paso 2 · Lleva el paquete') + '</div>'
			+ '<div class="pl-fm-who"><div style="min-width:0"><div class="pl-fm-eta" data-mapa-texto>' + esc(cmap.text || 'Buscando tu ubicación…') + '</div><div class="pl-fm-where">' + esc(dest) + '</div></div>'
			+ '<div class="pl-fm-icons">' + llegue + (!pickup && cu.phone ? '<a class="pl-fm-round" href="tel:+' + esc(cu.phone) + '" aria-label="Llamar al cliente">' + icon('tel', 20) + '</a>' : '') + '</div></div>'
			+ info + acts
			+ '<div class="pl-fm-more">' + body + linksHtml + '</div></section></div>';
	}


	var KIND = { cash_usd: 'Efectivo USD', cash_cup: 'Efectivo CUP', transfer_cup: 'Transferencia CUP', clasica: 'Tarjeta Clásica', eur: 'Efectivo EUR' };
	function cifraFalta(m) {
		if (!m || m.prepaid || m.zero) { return false; }
		if (m.productUsd === 0 || m.productUsd === '0' || m.productUsd === '0.00' || m.amountDue === 0) { return false; }
		return !!m.unknown;
	}
	function payOptions(m) {
		var o = [];
		if (m.prepaid || m.zero) { return o; }
		// Primera opción: cómo dice el pedido que paga (sin tasa). 29-oct (Ernesto: «no se entiende»): si el vale no dice
		// cuánto, no sale «Lo del vale» con un campo vacío: empieza por «Efectivo CUP» y escribe lo que cobró.
		if (cifraFalta(m)) {
			var tr = { k: 'transfer', label: m.transfer ? (KIND[m.kind] || 'Transferencia') : 'Transferencia' }, cash = { k: 'cup', label: 'Efectivo CUP' };
			o.push(m.transfer ? tr : cash, m.transfer ? cash : tr, { k: 'otra', label: 'Otra moneda' });
			return o;
		}
		o.push({ k: 'vale', label: KIND[m.kind] || m.label || 'Lo del vale', amount: m.productsText });
		if (m.kind !== 'cash_cup' && m.currency !== 'CUP') { o.push({ k: 'cup', label: 'Efectivo CUP' }); }
		if (!m.transfer) { o.push({ k: 'transfer', label: 'Transferencia', amount: cifraFalta(m) ? '' : m.productsText }); }
		o.push({ k: 'otra', label: 'Otra cantidad' });
		return o;
	}
	// Lo que se manda al servidor y lo que lleva a la tienda, según lo elegido.
	function payPlan(c) {
		var m = c.money, f = state.form, opts = payOptions(m), k = f.pay || (opts[0] && opts[0].k) || 'vale';
		if (m.prepaid || m.zero) { return { payload: {}, bring: m.change || {}, ok: true }; }
		if (k === 'vale' && !cifraFalta(m)) { return { payload: {}, bring: addMoney(m.transfer ? {} : m.products, m.change), ok: true }; }
		if (k === 'vale') {
			var cupv = num(f.cup);
			return { payload: { otra: 1, cup: cupv, como: m.transfer ? 'transferencia' : 'efectivo' }, bring: addMoney(m.transfer ? {} : { CUP: cupv }, m.change), ok: cupv > 0 };
		}
		if (k === 'cup' || (k === 'transfer' && cifraFalta(m))) {
			var cup = num(f.cup), tr = k === 'transfer';
			return { payload: { otra: 1, cup: cup, como: tr ? 'transferencia' : 'efectivo' }, bring: addMoney(tr ? {} : { CUP: cup }, m.change), ok: cup > 0 };
		}
		if (k === 'transfer') { return { payload: { otra: 1, usd: m.products.USD || 0, cup: m.products.CUP || 0, eur: m.products.EUR || 0, como: 'transferencia' }, bring: m.change || {}, ok: true }; }
		var by = { USD: num(f.usd), CUP: num(f.cupo), EUR: num(f.eur) }, trans = f.como === 'transferencia';
		return { payload: { otra: 1, usd: by.USD, cup: by.CUP, eur: by.EUR, como: trans ? 'transferencia' : 'efectivo' }, bring: addMoney(trans ? {} : by, m.change), ok: by.USD + by.CUP + by.EUR > 0 };
	}
	function bringNote(c) {
		var plan = payPlan(c);
		if (!plan.ok) { return 'Escribe lo que cobraste y aquí sale lo que llevas a la tienda.'; } // antes decía «No llevas dinero» con el campo vacío
		var t = moneyText(plan.bring);
		return t ? 'Lleva a la tienda <span style="font-weight:700">' + esc(t) + '</span> (lo que cobraste al cliente), antes de las 4:00 p. m.' : 'No llevas dinero a la tienda.'; // 3.14.69.16: más corto
	}

	function sheetEntregado(c) {
		var m = c.money, f = state.form, opts = payOptions(m), k = f.pay || (opts[0] && opts[0].k);
		var html = '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">¿Cuánto cobraste?</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div>'
			+ '<div class="pl-muted" style="font-size:16px;line-height:24px">Pedido #' + esc(c.number) + ' · ' + esc(c.customer.first || c.customer.name) + ' · ' + esc(c.customer.zone) + '</div>';
		if (m.prepaid || m.zero) {
			html += '<div class="pl-alert pl-alert--success">' + icon('bien', 20) + '<div><b>' + (m.zero && +m.fee > 0 ? 'Producto pagado ($0)' : 'Ya pagado') + '</b>' + (m.zero && +m.fee > 0 ? 'Cobrar solo mensajería · ' + esc(m.feeText || '') : 'Sin cobro en puerta.') + '</div></div>';
		} else {
			html += '<fieldset class="pl-fs"><legend>Cómo pagó</legend>';
			opts.forEach(function (o) {
				html += '<label class="pl-opt' + (o.k === k ? ' pl-opt--on' : '') + '"><span><input type="radio" name="pago" value="' + o.k + '" data-act="pay"' + (o.k === k ? ' checked' : '') + '> ' + esc(o.label) + '</span>' + (o.amount ? '<span class="pl-num">' + esc(o.amount) + '</span>' : '') + '</label>';
				if (o.k !== k) { return; }
				if (o.k === 'cup' || ((o.k === 'transfer' || o.k === 'vale') && cifraFalta(m))) {
					html += '<label class="pl-field">CUP que cobraste (solo productos)<input data-f="cup" type="number" inputmode="decimal" min="0" step="1" value="' + esc(f.cup || '') + '" placeholder="0"></label>';
				}
				if (o.k === 'otra') {
					html += '<div class="pl-fields"><label class="pl-field">USD<input data-f="usd" type="number" inputmode="decimal" min="0" step="0.01" value="' + esc(f.usd || '') + '" placeholder="0"></label><label class="pl-field">CUP<input data-f="cupo" type="number" inputmode="decimal" min="0" step="1" value="' + esc(f.cupo || '') + '" placeholder="0"></label>'
						+ (m.currency === 'EUR' ? '<label class="pl-field">EUR<input data-f="eur" type="number" inputmode="decimal" min="0" step="0.01" value="' + esc(f.eur || '') + '" placeholder="0"></label>' : '') + '</div>'
						+ '<div class="pl-pills" role="radiogroup" aria-label="Cómo pagó"><label class="pl-pill"><input type="radio" name="como" value="efectivo" data-act="como"' + (f.como !== 'transferencia' ? ' checked' : '') + '> Efectivo</label><label class="pl-pill"><input type="radio" name="como" value="transferencia" data-act="como"' + (f.como === 'transferencia' ? ' checked' : '') + '> Transferencia</label></div>'
						+ '<div class="pl-muted">Sin tu mensajería.</div>';
				}
			});
			html += '</fieldset>';
		}
		html += '<div class="pl-note">' + icon('dinero') + '<div id="pl-bring">' + bringNote(c) + '</div></div>';
		if (f.err) { html += '<div class="pl-err" role="alert">' + esc(f.err) + '</div>'; }
		html += '<button type="button" class="pl-btn pl-btn--primary pl-btn--lg pl-btn--block' + (state.busy === 'entregado-' + c.id ? ' pl-btn--busy' : '') + '" data-act="entregado" data-id="' + c.id + '">' + icon('bien') + 'Confirmar entregado</button>';
		return html;
	}

	var MOTIVOS = [['no_estaba', 'El cliente no estaba'], ['vale_mal', 'El vale está mal'], ['otro', 'Otro problema']];
	function sheetProblema(c) {
		var f = state.form;
		var html = '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">¿Qué pasó?</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div><div class="pl-muted" style="font-size:16px">#' + esc(c.number) + '</div><fieldset class="pl-fs"><legend>Motivo</legend>';
		MOTIVOS.forEach(function (o) { html += '<label class="pl-opt' + (f.motivo === o[0] ? ' pl-opt--on' : '') + '"><span><input type="radio" name="motivo" value="' + o[0] + '" data-act="motivo"' + (f.motivo === o[0] ? ' checked' : '') + '> ' + o[1] + '</span></label>'; });
		html += '</fieldset><label class="pl-field">Detalle' + (f.motivo === 'otro' ? '' : ' (opcional)') + '<textarea data-f="texto" maxlength="400" rows="2">' + esc(f.texto || '') + '</textarea></label>';
		if (f.err) { html += '<div class="pl-err" role="alert">' + esc(f.err) + '</div>'; }
		return html + '<button type="button" class="pl-btn pl-btn--primary pl-btn--lg pl-btn--block' + (state.busy === 'problema-' + c.id ? ' pl-btn--busy' : '') + '" data-act="problema" data-id="' + c.id + '">Avisar a la tienda</button>';
	}
	var HORAS = ['en 30 min', 'en 1 hora', 'en 2 horas', 'hoy por la tarde', 'mañana por la mañana'];
	/** «15:30» + hoy|mañana → «hoy a las 3:30 p. m.» */
	function horaTexto(hhmm, dia) {
		var p = String(hhmm || '').split(':'), h = parseInt(p[0], 10), m = p[1] || '00';
		if (!(h >= 0 && h <= 23)) { return ''; }
		return (dia === 'manana' ? 'mañana' : 'hoy') + ' a las ' + (h % 12 || 12) + ':' + m + (h < 12 ? ' a. m.' : ' p. m.');
	}
	function horaElegida() { var f = state.form; return f.hora === 'otra' ? horaTexto(f.hhmm, f.dia) : (f.hora || ''); }
	function sheetHora(c) {
		var f = state.form, sel = f.hora || '';
		var html = '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">¿A qué hora lo entregas?</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div>'
			+ '<div class="pl-muted" style="font-size:16px;line-height:24px">#' + esc(c.number) + ' · ' + esc(c.customer.zone) + (c.when ? ' · pidió ' + esc(c.when) : '') + '</div><fieldset class="pl-fs"><legend>Elige una</legend>';
		HORAS.concat(['otra']).forEach(function (h) {
			html += '<label class="pl-opt' + (sel === h ? ' pl-opt--on' : '') + '"><span><input type="radio" name="hora" value="' + esc(h) + '" data-act="hora-op"' + (sel === h ? ' checked' : '') + '> ' + (h === 'otra' ? 'Otra hora' : esc(h.charAt(0).toUpperCase() + h.slice(1))) + '</span></label>';
			if (h === 'otra' && sel === 'otra') {
				html += '<div class="pl-fields"><label class="pl-field">Día<select data-f="dia" style="min-height:48px;font-size:18px;border:1px solid var(--line-strong);border-radius:8px;padding:0 8px"><option value="hoy"' + (f.dia !== 'manana' ? ' selected' : '') + '>Hoy</option><option value="manana"' + (f.dia === 'manana' ? ' selected' : '') + '>Mañana</option></select></label><label class="pl-field">Hora<input data-f="hhmm" type="time" value="' + esc(f.hhmm || '') + '"></label></div>';
			}
		});
		html += '</fieldset>';
		if (f.err) { html += '<div class="pl-err" role="alert">' + esc(f.err) + '</div>'; }
		return html + '<button type="button" class="pl-btn pl-btn--primary pl-btn--lg pl-btn--block' + (state.busy === 'hora-' + c.id ? ' pl-btn--busy' : '') + '" data-act="hora" data-id="' + c.id + '">🕒 Guardar la hora</button>';
	}

	// franja-defecto-1512: cada opción es UN toque. Guarda lo mismo que la hora por WhatsApp (POST palla/hora → _cvd_bot_eta + _cvd_bot_eta_at + _cvd_palla_bot).
	// Los textos de las franjas vienen de la opción cvd_palla_franjas (borrador pendiente del Entrenador en franja-textos-borrador.md).
	function sheetFranja(c) {
		var fr = (C.franjas && C.franjas.length) ? C.franjas : [];
		var html = '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">' + esc(C.franjaLabel || 'Elegir hora') + '</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div>'
			+ '<div class="pl-muted" style="font-size:16px;line-height:24px">#' + esc(c.number) + ' · ' + esc((c.customer || {}).zone) + (c.when ? ' · pidió ' + esc(c.when) : '') + '</div><div class="pl-fs">';
		fr.forEach(function (t) {
			html += '<button type="button" class="pl-btn pl-btn--secondary pl-btn--lg pl-btn--block' + (state.busy === 'hora-' + c.id ? ' pl-btn--busy' : '') + '" data-act="franja" data-id="' + c.id + '" data-v="' + esc(t) + '">' + esc(t.charAt(0).toUpperCase() + t.slice(1)) + '</button>';
		});
		return html + '</div>';
	}

	function sheetPasar(c) {
		var list = ((state.hoy && state.hoy.companeros) || []).filter(function (p) { return !p.pausado; }), f = state.form; // relevo-1712
		var html = '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">¿A quién se la pasas?</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div>'
			+ '<p style="margin:0">#' + esc(c.number) + ' sigue siendo tuya hasta que acepte.' + (c.stage === 'route' ? ' Dale el paquete en mano.' : '') + '</p>';
		if (!list.length) { return html + '<p class="pl-empty">Nadie más usa Pa\'llá todavía.</p>'; }
		html += '<fieldset class="pl-fs"><legend>Compañeros</legend>';
		list.forEach(function (m) { html += '<label class="pl-opt' + (String(f.to) === String(m.id) ? ' pl-opt--on' : '') + '"><span><input type="radio" name="to" value="' + m.id + '" data-act="pasar-a"' + (String(f.to) === String(m.id) ? ' checked' : '') + '> ' + esc(m.name) + '</span></label>'; });
		html += '</fieldset>';
		if (f.err) { html += '<div class="pl-err" role="alert">' + esc(f.err) + '</div>'; }
		return html + '<button type="button" class="pl-btn pl-btn--primary pl-btn--lg pl-btn--block' + (state.busy === 'pasar-' + c.id ? ' pl-btn--busy' : '') + '" data-act="pasar" data-id="' + c.id + '">🔁 Pedir que la acepte</button>';
	}

	function sheetSuelto(c) {
		return '<div class="pl-sheet-head"><h1 class="pl-h1" id="pl-sheet-t">¿Sueltas la #' + esc(c.number) + '?</h1><a class="pl-x" href="#carrera/' + c.id + '" aria-label="Cerrar">' + icon('cerrar') + '</a></div>'
			+ '<p style="margin:0">Vuelve a quedar libre para otro.</p>'
			+ '<button type="button" class="pl-btn pl-btn--danger pl-btn--lg pl-btn--block' + (state.busy === 'suelto-' + c.id ? ' pl-btn--busy' : '') + '" data-act="suelto" data-id="' + c.id + '">Sí, la suelto</button><a class="pl-btn pl-btn--secondary pl-btn--block" data-act="atras" href="#carrera/' + c.id + '">No, sigo con ella</a>';
	}

	function screenDinero() {
		// 3.14.69.16 (Pedri 25-oct: historial y acumulado en vez de su Excel): pestañas Hoy · Historial.
		var d = state.hoy.dinero || { rows: [] }, tab = state.dineroTab === 'hist' ? 'hist' : 'hoy';
		var html = '<header class="pl-top"><h1 class="pl-h1">Mi dinero</h1></header>' + offlineBar() + '<main class="pl-main">';
		html += '<div class="pl-tabs" role="tablist"><button type="button" role="tab" aria-selected="' + (tab === 'hoy') + '" data-act="dtab" data-tab="hoy">Hoy</button><button type="button" role="tab" aria-selected="' + (tab === 'hist') + '" data-act="dtab" data-tab="hist">Historial</button></div>';
		if (tab === 'hist') { return html + historyHtml() + '</main>' + nav('dinero'); }
		html += '<div class="pl-tiles"><div class="pl-tile"><span class="pl-muted">Ganaste</span><span class="pl-amount">' + esc(d.earnedText || '0') + '</span><span class="pl-muted">CUP</span></div>'
			+ '<div class="pl-tile pl-tile--brand"><span style="font-size:14px">Efectivo para la tienda</span><span class="pl-amount' + ((d.pendingText || '').length > 9 ? ' pl-amount--sm' : '') + '">' + esc(d.pendingText || 'Nada') + '</span><span style="font-size:14px">' + esc(d.pendingText ? 'Lo que cobraste a los clientes. Llévalo ' + deadlinePlain(d.deadline) : 'Nada pendiente de llevar.') + '</span></div></div>';
		if (!d.rows.length) { html += '<p class="pl-empty">Hoy todavía no entregaste.</p>'; }
		else { html += rowsHtml(d.rows); }
		html += '<a class="pl-btn pl-btn--link" href="' + esc(C.storeMap || '#') + '" target="_blank" rel="noopener noreferrer">' + icon('tienda', 20) + 'Cómo llegar a la tienda</a>';
		return html + '</main>' + nav('dinero');
	}
	function rowsHtml(rows) {
		return '<div class="pl-list">' + rows.map(function (r) {
			return '<div class="pl-li"><div><span class="pl-strong">#' + esc(r.number) + ' · ' + esc(r.zone) + '</span><span class="pl-muted">' + esc(r.feeText) + '</span></div><div class="pl-end">' + (r.cash ? '<span class="pl-strong pl-num">' + esc(r.cash) + '</span>' : '') + (r.pending ? badge('warning', 'Falta llevar') : badge('success', '✓')) + '</div></div>';
		}).join('') + '</div>';
	}
	function loadHistory() {
		if (state.histLoading) { return; }
		state.histLoading = true;
		api('historial?dias=31').then(function (res) {
			state.histLoading = false;
			if (res.status === 200 && res.data.ok) { state.hist = res.data; store.set(PFX + 'hist', JSON.stringify(res.data)); }
			else { throw new Error('hist'); }
			render();
		}).catch(function () {
			state.histLoading = false;
			try { state.hist = JSON.parse(store.get(PFX + 'hist') || 'null'); } catch (e) { state.hist = null; }
			state.hist = state.hist ? Object.assign({ old: true }, state.hist) : { error: true };
			render();
		});
	}
	function historyHtml() {
		var hs = state.hist;
		if (!hs) { loadHistory(); return '<p class="pl-empty">Cargando…</p>'; }
		if (hs.error) { return '<p class="pl-empty">Sin señal. <button type="button" class="pl-btn pl-btn--link" data-act="hist-retry">Probar otra vez</button></p>'; }
		var tile = function (label, t) { return '<div class="pl-tile"><span class="pl-muted">' + label + '</span><span class="pl-amount pl-amount--sm">' + esc(t.earnedText) + '</span><span class="pl-muted">' + t.count + (t.count === 1 ? ' carrera' : ' carreras') + '</span></div>'; };
		var html = (hs.old ? '<p class="pl-muted">Sin señal: es lo de la última vez.</p>' : '') + '<div class="pl-tiles">' + tile('Esta semana', hs.semana) + tile('Este mes', hs.mes) + '</div>';
		if (!hs.days.length) { return html + '<p class="pl-empty">Todavía no hay carreras entregadas.</p>'; }
		hs.days.forEach(function (day) {
			html += '<div class="pl-row pl-day"><span class="pl-strong">' + esc(day.label) + '</span><span class="pl-muted">' + day.count + ' · ' + esc(day.earnedText) + '</span></div>' + rowsHtml(day.rows);
		});
		return html;
	}

	function screenAyuda(id) {
		// 3.14.69.16 (Pedri 25-oct): se elige la carrera (no solo la última) y «sin señal» se explica en dos líneas.
		var mine = (state.hoy && state.hoy.carreras) || [];
		var offerId = /^oferta-/.test(id) ? id.slice(7) : '';
		var c = offerId ? null : (findCarrera(id) || mine[0] || null);
		var o = offerId ? findOffer(offerId) : null;
		var n = c ? c.number : (o ? o.number : '');
		var html = '<header class="pl-top"><h1 class="pl-h1">Ayuda</h1></header>' + offlineBar();
		html += '<main class="pl-main">';
		// 29-oct (Ernesto: «no se entiende»): «Sin señal» solo cuando de verdad no hay señal.
		if (state.offline) { html += '<section class="pl-card"><div class="pl-strong">Sin señal</div><div>Lo que ya cogiste sigue aquí, y lo que toques se manda solo al volver la señal.</div></section>'; }
		if (state.queue.length) { html += '<div class="pl-note">' + icon('sincronizar', 20) + '<div>' + state.queue.length + (state.queue.length === 1 ? ' acción guardada' : ' acciones guardadas') + ', esperando la señal.</div></div>'; }
		if (c || o) {
			html += '<h2 class="pl-h2">Si la app falla, escribe en WhatsApp</h2>';
			if (mine.length > 1) { html += '<div class="pl-chips">' + mine.map(function (x) { return '<a class="pl-chip' + (c && String(x.id) === String(c.id) ? ' is-on' : '') + '" href="#ayuda/' + x.id + '">#' + esc(x.number) + '</a>'; }).join('') + '</div>'; }
			var w = c ? wordFor(c) : null;
			var cmds = o ? [['Yo', 'En el grupo, debajo del anuncio de #' + n]] : [[w.entregado, 'Entregado y cobrado'], [w.problema, 'Algo salió mal'], [w.suelto, 'La sueltas']];
			// 3.14.69.8: solo lo que el bot en vivo entiende («Recogí» se toca en la app y va en la cola).
			html += '<div class="pl-list">' + cmds.map(function (x) {
				return '<div class="pl-li"><div><span class="pl-num" style="font-weight:700">' + esc(x[0]) + '</span><span class="pl-muted">' + esc(x[1]) + '</span></div><button type="button" class="pl-btn pl-btn--link" data-act="copiar" data-text="' + esc(x[0]) + '" aria-label="Copiar ' + esc(x[0]) + '">Copiar</button></div>';
			}).join('') + '</div>';
		}
		var ps = pushState();
		if (NATIVE) { html += '<p class="pl-muted">🔔 Avisos de la app: ' + esc(nativeStatus() || 'activos') + '</p>'; }
		else if (ps === 'on') { html += '<p class="pl-muted">🔔 Avisos activados · <button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="push-test">Probar</button> · <button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="push-off">Quitar</button></p>'; }
		html += '<a class="pl-btn pl-btn--secondary pl-btn--block" href="https://wa.me/' + esc(C.whatsapp || '') + '" target="_blank" rel="noopener noreferrer">' + icon('mensaje') + 'Escribir a la tienda por WhatsApp</a>'
			+ '<a class="pl-btn pl-btn--link pl-btn--block" href="/palla/chofer/?modo=chofer">¿Llevas viajes en triciclo o taxi? Ábrelos aquí</a></main>'; // 3.14.198: una sola Pa'llá
		return html + nav('ayuda');
	}

	function screenBlocked() {
		var b = state.blocked || {};
		var title = { palla_token: 'Entra otra vez', palla_closed: 'Todavía no está abierta', palla_not_tester: 'Pa\'llá está en prueba', palla_not_messenger: 'Solo para mensajeros', palla_nolink: 'Entra en Pa\'llá' }[b.code] || 'No puedes entrar ahora';
		// 3.14.69.18: en la app de Android, si se abrió sin el enlace, se puede pegar aquí.
		// 3.14.203 (palla-luz-entrar-1512): pantalla Entrar nueva, elegida por Ernesto (v3 · variante 2, icono insignia sobre la hoja).
		// Mismos ids y data-act que antes (pl-tel, pl-cod, pl-enlace, codigo, codigo-sms, entrar, enlace): la lógica no cambia.
		if (b.code === 'palla_nolink' || b.code === 'palla_token') {
			return '<main class="cv-ent cv-ent--palla"><div class="cv-ent-cielo"></div><div class="cv-ent-hoja">' + ENT_ICO
				+ (b.code === 'palla_token' && b.message ? '<p class="cv-ent-msg cv-ent-msg--arriba" role="alert">' + esc(b.message) + '</p>' : '')
				+ '<label class="cv-ent-tit" for="pl-tel">Tu móvil</label><div class="cv-ent-tel"><span class="pref">+53</span><input id="pl-tel" type="tel" inputmode="numeric" autocomplete="tel" maxlength="12" placeholder="5123 4567" value="' + esc(state.entrarTel || '') + '"></div>'
				+ (state.entrarAdmin ? '<p class="cv-ent-msg" role="alert"><b>Pide el código al administrador.</b> ' + esc(state.entrarAdmin) + '</p>' : '')
				+ (state.entrarPaso === 'codigo' ? '<div class="cv-ent-cod"><label for="pl-cod">Código de 4 números</label><input id="pl-cod" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="4" placeholder="····"></div><button type="button" class="cv-ent-btn" data-act="entrar">Entrar</button><p class="cv-ent-msg">¿No llega? ' + (state.entrarSms ? '<button type="button" class="cv-ent-en" data-act="codigo-sms">Mándamelo por SMS</button> · ' : '') + (state.entrarEmail !== false ? '<button type="button" class="cv-ent-en" data-act="codigo-email">Mándamelo al correo</button> · ' : '') + 'o pídeselo en la tienda.</p>'
					: '<button type="button" class="cv-ent-btn" data-act="codigo">Mandarme el código</button>')
				+ (C.whatsapp ? '<a class="cv-ent-link" href="https://wa.me/' + esc(C.whatsapp) + '?text=' + encodeURIComponent('Pa\'llá') + '" target="_blank" rel="noopener noreferrer">O pide tu enlace a la tienda</a>' : '')
				+ (NATIVE ? '<details class="cv-ent-mas"><summary>¿Ya tienes el enlace? Pégalo aquí</summary><input id="pl-enlace" class="cv-ent-pega" type="url" inputmode="url" autocomplete="off" placeholder="https://casaviva.company/palla/#k=…"><button type="button" class="cv-ent-btn cv-ent-btn--2" data-act="enlace">Entrar</button></details>' : '')
				+ '</div></main>';
		}
		var paste = NATIVE && (b.code === 'palla_nolink' || b.code === 'palla_token') ? '<label class="pl-field" style="width:100%">Pega tu enlace de Pa\'llá<input id="pl-enlace" type="url" inputmode="url" autocomplete="off" placeholder="https://casaviva.company/palla/#k=…"></label><button type="button" class="pl-btn pl-btn--primary pl-btn--block" data-act="enlace">Entrar</button>' : '';
		// 3.14.116 (3-nov, Lázaro: «la descargué pero me dice de un enlace»): un toque abre WhatsApp con «Pa'llá» escrito y el bot contesta con el enlace.
		// 3.14.178 (auditoría 3-dic): entrar con el móvil y un código, sin escribir al bot ni esperar un enlace.
		var login = (b.code === 'palla_nolink' || b.code === 'palla_token') ? '<p>Escribe tu móvil y te mandamos un código de 4 números.</p>'
			+ '<label class="pl-field" style="width:100%">Tu móvil<input id="pl-tel" type="tel" inputmode="numeric" autocomplete="tel" maxlength="12" placeholder="5xxxxxxx" value="' + esc(state.entrarTel || '') + '"></label>'
			+ (state.entrarAdmin ? '<p class="pl-muted" role="alert"><b>Pide el código al administrador.</b> ' + esc(state.entrarAdmin) + '</p>' : '')
			+ (state.entrarPaso === 'codigo' ? '<label class="pl-field" style="width:100%">Código<input id="pl-cod" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="4" placeholder="····"></label><button type="button" class="pl-btn pl-btn--primary pl-btn--block" data-act="entrar">Entrar</button><p class="pl-muted">¿No llega? ' + (state.entrarSms ? '<button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="codigo-sms">Mándamelo por SMS</button> · ' : '') + (state.entrarEmail !== false ? '<button type="button" class="pl-btn pl-btn--link" style="padding:0;min-height:0" data-act="codigo-email">Mándamelo al correo</button> · ' : '') + 'o pídeselo en la tienda.</p>'
				: '<button type="button" class="pl-btn pl-btn--primary pl-btn--block" data-act="codigo">Mandarme el código</button>') : '';
		var ask = (b.code === 'palla_nolink' || b.code === 'palla_token') && C.whatsapp ? '<p>Toca el botón, envía el mensaje y en un momento te llega <b>tu enlace</b> por WhatsApp. Tócalo y entras.</p><a class="pl-btn pl-btn--primary pl-btn--block" href="https://wa.me/' + esc(C.whatsapp) + '?text=' + encodeURIComponent('Pa\'llá') + '" target="_blank" rel="noopener noreferrer">' + icon('mensaje') + 'Pedir mi enlace por WhatsApp</a>' : '';
		var ayuda = !ask && C.whatsapp ? '<a class="pl-btn pl-btn--secondary pl-btn--block" href="https://wa.me/' + esc(C.whatsapp) + '?text=' + encodeURIComponent('Hola, soy mensajero de Pa\'llá y la app me dice: ' + (b.message || title)) + '" target="_blank" rel="noopener noreferrer">' + icon('mensaje') + 'Ayuda por WhatsApp</a>' : ''; // 3.14.184 (top 8 · 6)
		return '<main class="pl-closed"><h1>' + esc(title) + '</h1>' + (ask || paste || login ? '' : '<p>' + esc(b.message || '') + '</p>') + ayuda + login + (login && ask ? '<p style="margin-top:18px">O pídelo por WhatsApp:</p>' + ask.replace(/<p>.*?<\/p>/, '').replace('pl-btn--primary', 'pl-btn--secondary') : ask) + (paste ? '<p style="margin-top:18px">¿Ya tienes el enlace? Pégalo aquí:</p>' + paste.replace('pl-btn--primary', 'pl-btn--secondary') : '') + '<button type="button" class="pl-btn pl-btn--secondary" data-act="retry">Probar otra vez</button></main>';
	}

	function practiceBar() {
		var on = P.online;
		return '<div class="pl-practica" role="region" aria-label="Modo práctica"><span><b>PRÁCTICA</b> · nada es real</span>'
			+ '<button type="button" data-act="p-senal" aria-pressed="' + (on ? 'true' : 'false') + '">' + (on ? 'Con señal' : 'Sin señal') + '</button>'
			+ '<label class="pl-sr" for="pl-evento">Simular algo de fuera</label><select id="pl-evento" data-act="p-evento"><option value="">Pasa algo…</option><option value="otro">Otro mensajero coge una</option><option value="nueva">Sale una carrera nueva</option><option value="quita">La tienda me quita una</option><option value="cancela">La tienda cancela una mía</option><option value="recibido">La tienda recibe mi dinero</option><option value="acepta">Mi compañero acepta mi pase</option><option value="mepasan">Un compañero me pasa una</option></select>'
			+ '<button type="button" data-act="p-reset">Reiniciar</button></div>';
	}

	function kitModel(r) {
		var offers = homeOffers();
		var c = r.id ? (findCarrera(r.id) || (r.view === 'hecho' ? state.ultimaCarrera : null)) : null;
		var escribir = C.whatsapp ? ('https://wa.me/' + C.whatsapp + '?text=' + encodeURIComponent("Pa'llá")) : '#';
		return {
			view: r.view, id: r.id, C: C, state: state,
			blocked: state.blocked, loading: state.loading, hoy: state.hoy,
			offline: P ? !P.online : !!(state.offline || navigator.onLine === false),
			practica: !!P, permisosOk: store.get('palla.permisos') === '1' || !!P,
			entrarTel: state.entrarTel || '', entrarPaso: state.entrarPaso || '',
			entrarSms: !!state.entrarSms, entrarEmail: state.entrarEmail, entrarAdmin: state.entrarAdmin || '', // palla-codigo-correo-1712
			ent: state.ent || {}, entErr: state.entErr || '', registro: !!state.registro, nativo: !!NATIVE, // palla-entrada-1712
			codigo: state.codigo || '', codigoMal: !!state.codigoMal,
			pending: state.pending, fase: state.fase, offers: offers,
			verInicio: !!state.verInicio,
			carrera: c, form: state.form || {}, busy: state.busy,
			disp: state.hoy && state.hoy.disp, dinero: state.hoy && state.hoy.dinero,
			dineroTab: state.dineroTab || 'hoy', hist: state.hist,
			carreras: (state.hoy && state.hoy.carreras) || [],
			pases: (state.hoy && state.hoy.pases) || [],
			activarAvisos: !NATIVE && !P && !!pushAllowed() && state.pushDevice !== true && (!iosSafari() || installed()),
			instalarPalla: !NATIVE && !P && /Android/i.test(navigator.userAgent || ''),
			nativePerms: nativePerms(),
			histVale: state.histVale && state.histVale.id === r.id ? state.histVale : null,
			programadas: (state.hoy && state.hoy.programadas) || [],
			tarifas: state.tarifas || (C && C.tarifas) || [],
			tarifaQ: state.tarifaQ || '', tarifaRecientes: state.tarifaRecientes || [],
			muniAbierto: state.muniAbierto || '',
			permisos: state.permisos || { sonido: true, ubicacion: true, despierto: true },
			avisosOn: pushState() === 'on' || !!store.get(PFX + 'sonido'),
			zonas: state.zonasDraft || ((state.hoy && state.hoy.disp && state.hoy.disp.zonas) || []),
			solo: state.soloDraft != null ? state.soloDraft : !!(state.hoy && state.hoy.disp && state.hoy.disp.solo),
			hasta: state.hastaDraft != null ? state.hastaDraft : ((state.hoy && state.hoy.disp && state.hoy.disp.hasta) || ''),
			todasZonas: (state.hoy && state.hoy.disp && state.hoy.disp.todas) || (C && C.zonas) || [],
			companeros: (state.hoy && state.hoy.companeros) || [],
			buscaCompa: state.buscaCompa || '', compaTab: state.compaTab || 'recientes',
			recientes: (function () { try { return JSON.parse(store.get(PFX + 'recientes') || '[]'); } catch (e) { return []; } })(),
			confirmarSalir: !!state.confirmarSalir, confirmarDeposito: state.confirmarDeposito || null, cobro: state.cobro, toast: state.toast, vivo: state.vivo || {},
			cuenta: state.cuenta || null, ofKm: state.ofKm || {}, // mi-cuenta-1712
			perfil: state.perfil || null, perfilFoto: state.perfilFoto || '', perfilSubiendo: !!state.perfilSubiendo, // palla-perfil-1712
			transf: state.transf || null, transfLoading: !!state.transfLoading, transfForm: state.transfForm || {}, transfPreview: state.transfPreview || '', transfSubiendo: !!state.transfSubiendo, transfErr: state.transfErr || '', transfOk: state.transfOk || '', transfCopiado: state.transfCopiado || '', // palla-transferencias-1712
			miTarjeta: state.miTarjeta || null, mtLoading: !!state.mtLoading, mtForm: state.mtForm || {}, mtGuardando: !!state.mtGuardando, mtErr: state.mtErr || '', mtOk: state.mtOk || '', mtCopiado: state.mtCopiado || '', mtConfirmBorrar: !!state.mtConfirmBorrar, // palla-tarjeta-mensajero-1712
			histDet: state.histDet || null, histPeriodo: state.histPeriodo || 'mes', histDetLoading: !!state.histDetLoading, histDetMas: !!state.histDetMas, // palla-historial-1712
			avisos: state.avisos || null, avisosLoading: !!state.avisosLoading, avisosNoLeidos: state.avisosNoLeidos, // palla-avisos-1712
			vehiculo: state.vehiculo || null, vehForm: state.vehForm || {}, vehPreview: state.vehPreview || '', vehSubiendo: !!state.vehSubiendo, vehErr: state.vehErr || '', vehOk: state.vehOk || '',
			reputacion: state.reputacion || null,
			segForm: state.segForm || {}, segGuardando: !!state.segGuardando, segErr: state.segErr || '', segOk: state.segOk || '',
			enlaceTienda: escribir, escribir: escribir,
			llegar: c ? goUrl(c) : (C.storeMap || '#')
		};
	}
	function renderKit() {
		var r = route();
		if (['carrera', 'pedido', 'vale-qr', 'cobrar', 'algo', 'problema', 'suelto', 'pasar', 'esperando'].indexOf(r.view) !== -1 && r.id && !findCarrera(r.id) && state.hoy) {
			r = { view: 'carreras', id: '' };
			if (history.replaceState) { history.replaceState(null, '', '#carreras'); } // qa-1712: sin hash viejo de una carrera que ya no es tuya
		}
		var view = r.view + '/' + r.id;
		var scroll = view === lastView ? readKitScroll() : { win: 0, pane: 0 };
		var entraCuenta = r.view === 'cuenta' && lastView.indexOf('cuenta/') !== 0; // mi-cuenta-1712: al entrar, datos frescos
		var entraTransf = r.view === 'transferir' && lastView.indexOf('transferir/') !== 0; // palla-transferencias-1712
		var entraMiTarjeta = r.view === 'mi-tarjeta' && lastView.indexOf('mi-tarjeta/') !== 0; // palla-tarjeta-mensajero-1712
		var entraHistorial = r.view === 'historial' && lastView.indexOf('historial/') !== 0; // palla-historial-1712
		var entraAvisos = r.view === 'avisos' && lastView.indexOf('avisos/') !== 0; // palla-avisos-1712
		app.innerHTML = window.PallaUI.pintar(kitModel(r));
		writeKitScroll(scroll);
		lastView = view;
		mountHomeMap();
		mountVivo(r); // seguimiento-vivo-1712
		if (window.PallaBici) {
			var riding = !!(state.hoy && state.hoy.disp && state.hoy.disp.on);
			if (riding) { window.PallaBici.start(); } else { window.PallaBici.stop(); }
		}
		ofertaKm(); // mi-cuenta-1712: distancia por carretera en «Carrera nueva»
		if (entraCuenta && poll) { pollSoon(); }
		if (r.view === 'cuenta' && !state.cuentaLoading && (entraCuenta || !state.cuenta || Date.now() - (state.cuentaAt || 0) > 60000)) { loadCuenta(); } // mi-cuenta-1712
		if (r.view === 'transferir' && state.hoy && state.token && !state.blocked && !state.transfLoading && (entraTransf || !state.transf || Date.now() - (state.transfAt || 0) > 60000)) { loadTransferencias(); } // palla-transferencias-1712
		if (r.view === 'mi-tarjeta' && state.hoy && state.token && !state.blocked && !state.mtLoading && (entraMiTarjeta || !state.miTarjeta || Date.now() - (state.mtAt || 0) > 60000)) { loadMiTarjeta(); } // palla-tarjeta-mensajero-1712
		if (r.view === 'historial' && r.id && state.hoy && state.token && !state.blocked && (!state.histVale || state.histVale.id !== r.id)) { loadVale(r.id); }
		if (r.view === 'historial' && !r.id && state.hoy && state.token && !state.blocked && !state.histDetLoading && (entraHistorial || !state.histDet || Date.now() - (state.histDetAt || 0) > 60000)) { loadHistorialDetalle(state.histPeriodo || 'mes', false); } // palla-historial-1712
		if (r.view === 'avisos' && state.hoy && state.token && !state.blocked && !state.avisosLoading && (entraAvisos || !state.avisos || Date.now() - (state.avisosAt || 0) > 60000)) { loadAvisos(); } // palla-avisos-1712
		if (r.view === 'dinero' && !state.hist && !state.histLoading) { loadHistory(); }
		if (['perfil', 'seguridad', 'dinero', 'vehiculo', 'reputacion'].indexOf(r.view) !== -1 && state.hoy && state.token && !state.blocked && !state.perfilLoading && (!state.perfil || Date.now() - (state.perfilAt || 0) > 60000)) { loadPerfil(); } // palla-perfil-1712
		if (r.view === 'vehiculo' && state.hoy && state.token && !state.blocked && !state.vehLoading && (!state.vehiculo || Date.now() - (state.vehAt || 0) > 60000)) { loadVehiculo(); }
		if (r.view === 'reputacion' && state.hoy && state.token && !state.blocked && !state.repLoading && (!state.reputacion || Date.now() - (state.repAt || 0) > 60000)) { loadReputacion(); }
		if ((r.view === 'tarifas') && !state.tarifasLoading && !(state.tarifas || (C && C.tarifas) || []).length) { loadTarifas(); }
		if (window.PallaUpdate && window.PallaUpdate.sync) { window.PallaUpdate.sync(); }
		var carreraAbierta = r.id ? findCarrera(r.id) : null;
		if (carreraAbierta && carreraAbierta.pase && carreraAbierta.pase.at && !state.paseCaducando) {
			var stamp = Date.parse(String(carreraAbierta.pase.at).replace(' ', 'T') + 'Z');
			if (stamp && Date.now() - stamp > ((C.paseMin || 5) * 60000)) {
				state.paseCaducando = carreraAbierta.id;
				passCall('pase', { order: carreraAbierta.id, decision: 'cancelar' }, 'pase-' + carreraAbierta.id, function () { state.paseCaducando = 0; });
			}
		}
	}
	// palla-perfil-1712: «Perfil» (GET /palla/perfil). Sin señal: lo último guardado; si nunca llegó, se pinta con «hoy» y «—».
	function loadPerfil() {
		if (P) { return; }
		state.perfilLoading = true;
		api('perfil').then(function (res) {
			state.perfilLoading = false; state.perfilAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) { state.perfil = res.data; store.set(PFX + 'perfil', JSON.stringify(res.data)); render(); return; }
			throw new Error('perfil');
		}).catch(function () {
			state.perfilLoading = false; state.perfilAt = Date.now();
			if (!state.perfil) { try { state.perfil = JSON.parse(store.get(PFX + 'perfil') || 'null'); } catch (e) { state.perfil = null; } if (state.perfil) { render(); } }
		});
	}
	// Foto de perfil: se reduce en el móvil (lado 1024 px, JPEG) para que suba rápido con datos; el servidor la deja en 512 px.
	function reducirFoto(file) {
		return new Promise(function (resolve) {
			if (!file || !/^image\//.test(file.type || '') || !window.URL || !document.createElement('canvas').toBlob) { resolve(file); return; }
			var url = URL.createObjectURL(file), img = new Image();
			img.onload = function () {
				var s = Math.min(1, 1024 / Math.max(img.naturalWidth || 1, img.naturalHeight || 1));
				var cv = document.createElement('canvas'); cv.width = Math.max(1, Math.round(img.naturalWidth * s)); cv.height = Math.max(1, Math.round(img.naturalHeight * s));
				cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height);
				cv.toBlob(function (b) { URL.revokeObjectURL(url); resolve(b && b.size < file.size ? new File([b], 'perfil.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.86);
			};
			img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
			img.src = url;
		});
	}
	
	// palla-pantallas-perfil-1712: Mi vehículo, Reputación y estadísticas, Cuenta y seguridad
	function loadVehiculo() {
		if (P) { return; }
		state.vehLoading = true;
		api('vehiculo').then(function (res) {
			state.vehLoading = false; state.vehAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) {
				state.vehiculo = res.data;
				if (!state.vehForm || !state.vehForm._dirty) {
					state.vehForm = { tipo: res.data.tipo || 'moto', marca: res.data.marca || '', color: res.data.color || '', chapa: res.data.chapa || '' };
				}
				render();
			}
		}).catch(function () { state.vehLoading = false; state.vehAt = Date.now(); });
	}
	function loadReputacion() {
		if (P) { return; }
		state.repLoading = true;
		api('perfil/reputacion').then(function (res) {
			state.repLoading = false; state.repAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) { state.reputacion = res.data; render(); }
		}).catch(function () { state.repLoading = false; state.repAt = Date.now(); });
	}
	function reducirVehFoto(file) {
		return new Promise(function (resolve) {
			var img = new Image(), url = URL.createObjectURL(file);
			img.onload = function () {
				try {
					var s = Math.min(1, 1200 / Math.max(img.naturalWidth, img.naturalHeight));
					var cv = document.createElement('canvas');
					cv.width = Math.max(1, Math.round(img.naturalWidth * s)); cv.height = Math.max(1, Math.round(img.naturalHeight * s));
					var ctx = cv.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height); ctx.drawImage(img, 0, 0, cv.width, cv.height);
					cv.toBlob(function (b) { URL.revokeObjectURL(url); resolve(b && b.size < file.size ? new File([b], 'vehiculo.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.86);
				} catch (e) { URL.revokeObjectURL(url); resolve(file); }
			};
			img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
			img.src = url;
		});
	}
	function guardarVehiculo() {
		if (P) { showToast('En la práctica no se guarda el vehículo.'); return; }
		if (state.vehSubiendo) { return; }
		var v = state.vehiculo || (state.perfil && state.perfil.vehiculo) || {};
		var f = state.vehForm || {};
		var tipo = f.tipo || v.tipo || 'moto';
		var marca = String(f.marca != null ? f.marca : (v.marca || '')).trim();
		var color = String(f.color != null ? f.color : (v.color || '')).trim();
		var chapa = String(f.chapa != null ? f.chapa : (v.chapa || '')).trim();
		state.vehErr = ''; state.vehOk = '';
		if (marca.length < 2) { state.vehErr = 'Escribe la marca y el modelo de tu vehículo.'; render(); return; }
		if (color.length < 2) { state.vehErr = 'Escribe el color de tu vehículo.'; render(); return; }
		if (tipo !== 'bici' && chapa.length < 3) { state.vehErr = 'Escribe la chapa de tu vehículo.'; render(); return; }
		if (!state.vehFile && !v.foto) { state.vehErr = 'Sube una foto real de tu vehículo.'; render(); return; }
		state.vehSubiendo = true; render();
		var prep = state.vehFile ? reducirVehFoto(state.vehFile) : Promise.resolve(null);
		prep.then(function (imgFile) {
			var fd = new FormData();
			fd.append('tipo', tipo); fd.append('marca', marca); fd.append('color', color); fd.append('chapa', chapa);
			if (imgFile) { fd.append('foto', imgFile, imgFile.name || 'vehiculo.jpg'); }
			return fetch(API + 'vehiculo', { method: 'POST', headers: { 'X-Palla-Token': state.token }, body: fd, cache: 'no-store', credentials: 'omit' });
		}).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j._status = r.status; return j; }); })
		.then(function (j) {
			state.vehSubiendo = false;
			if (!j || !j.ok) { state.vehErr = (j && j.message) || 'No se pudo guardar el vehículo.'; render(); return; }
			state.vehiculo = j; state.vehFile = null; state.vehPreview = '';
			state.vehForm = { tipo: j.tipo, marca: j.marca, color: j.color, chapa: j.chapa };
			state.vehOk = j.message || 'Vehículo enviado a revisión.';
			if (state.perfil) { state.perfil.vehiculo = Object.assign({}, state.perfil.vehiculo || {}, j, { texto: j.resumen || j.tipoTexto }); store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
			render();
		}).catch(function () { state.vehSubiendo = false; state.vehErr = 'Sin conexión. Inténtalo otra vez.'; render(); });
	}
	// palla-transferencias-1712: Tarjetas receptoras y envío de comprobante de transferencia
	function loadTransferencias() {
		if (P || !state.token) { return; }
		state.transfLoading = true;
		api('transferencias').then(function (res) {
			state.transfLoading = false; state.transfAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) {
				state.transf = res.data;
				var tf = state.transfForm || {};
				if (!tf._dirty) {
					var pend = res.data.saldo && res.data.saldo.pendiente > 0 ? String(res.data.saldo.pendiente) : '';
					var firstId = res.data.tarjetas && res.data.tarjetas[0] ? res.data.tarjetas[0].id : '';
					state.transfForm = { tarjeta_id: tf.tarjeta_id || firstId, monto: pend, referencia: tf.referencia || '' };
				}
				render();
			}
		}).catch(function () { state.transfLoading = false; render(); });
	}
	function copiarDatoTransf(valor, key) {
		if (!valor) { return; }
		var done = function () {
			state.transfCopiado = key;
			clearTimeout(state.transfCopiadoT);
			state.transfCopiadoT = setTimeout(function () { state.transfCopiado = ''; render(); }, 2000);
			showToast('Copiado.');
			render();
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(valor).then(done, function () {
				try {
					var ta = document.createElement('textarea'); ta.value = valor; ta.style.position = 'fixed'; ta.style.opacity = '0';
					document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done();
				} catch (e) { showToast(valor); }
			});
		} else {
			try {
				var ta2 = document.createElement('textarea'); ta2.value = valor; ta2.style.position = 'fixed'; ta2.style.opacity = '0';
				document.body.appendChild(ta2); ta2.select(); document.execCommand('copy'); document.body.removeChild(ta2); done();
			} catch (e2) { showToast(valor); }
		}
	}
	function enviarTransferencia() {
		if (P) { showToast('En la práctica no se envían comprobantes.'); return; }
		if (state.transfSubiendo) { return; }
		var tr = state.transf || {};
		var tarjetas = tr.tarjetas || [];
		var f = state.transfForm || {};
		var tid = f.tarjeta_id || (tarjetas[0] ? tarjetas[0].id : '');
		var pend = tr.saldo && tr.saldo.pendiente > 0 ? String(tr.saldo.pendiente) : '';
		var montoStr = String(f.monto != null ? f.monto : pend).replace(/[^\d]/g, '');
		var monto = parseInt(montoStr, 10) || 0;
		var ref = String(f.referencia || '').trim();
		state.transfErr = ''; state.transfOk = '';
		if (!tid) { state.transfErr = 'Elige la tarjeta a la que hiciste la transferencia.'; render(); return; }
		if (monto <= 0) { state.transfErr = 'Escribe el monto enviado en CUP.'; render(); return; }
		if (!state.transfFile) { state.transfErr = 'Sube la captura del comprobante.'; render(); return; }
		state.transfSubiendo = true; render();
		reducirVehFoto(state.transfFile).then(function (imgFile) {
			var fd = new FormData();
			fd.append('tarjeta_id', tid);
			fd.append('monto', String(monto));
			if (ref) { fd.append('referencia', ref); }
			fd.append('comprobante', imgFile, imgFile.name || 'comprobante.jpg');
			return fetch(API + 'transferencias', { method: 'POST', headers: { 'X-Palla-Token': state.token }, body: fd, cache: 'no-store', credentials: 'omit' });
		}).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j._status = r.status; return j; }); })
		.then(function (j) {
			state.transfSubiendo = false;
			if (!j || !j.ok) { state.transfErr = (j && j.message) || 'No se pudo enviar el comprobante.'; render(); return; }
			state.transf = j; state.transfAt = Date.now();
			state.transfFile = null; state.transfPreview = '';
			var nextPend = j.saldo && j.saldo.pendiente > 0 ? String(j.saldo.pendiente) : '';
			state.transfForm = { tarjeta_id: tid, monto: nextPend, referencia: '' };
			state.transfOk = j.message || 'Comprobante enviado. Queda en revisión.';
			render();
		}).catch(function () { state.transfSubiendo = false; state.transfErr = 'Sin conexión. Inténtalo otra vez.'; render(); });
	}
	// palla-tarjeta-mensajero-1712: Tarjeta del mensajero para cobrar
	function loadMiTarjeta() {
		if (P || !state.token) { return; }
		state.mtLoading = true;
		api('mi-tarjeta').then(function (res) {
			state.mtLoading = false; state.mtAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok && res.data.tarjeta) {
				state.miTarjeta = res.data.tarjeta;
				if (!state.mtForm || !state.mtForm._dirty) {
					var t = res.data.tarjeta;
					state.mtForm = { numero: t.numero || '', movil: t.movil || '', titular: t.titular || '', banco: t.banco || 'Transfermóvil', moneda: t.moneda || 'CUP' };
				}
				if (state.perfil) { state.perfil.miTarjeta = res.data.tarjeta; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
				render();
			}
		}).catch(function () { state.mtLoading = false; render(); });
	}
	function copiarMiTarjeta(valor) {
		if (!valor) { return; }
		var done = function () {
			state.mtCopiado = 'num';
			clearTimeout(state.mtCopiadoT);
			state.mtCopiadoT = setTimeout(function () { state.mtCopiado = ''; render(); }, 2000);
			showToast('Copiado.');
			render();
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(valor).then(done, function () { showToast(valor); });
		} else {
			try {
				var ta = document.createElement('textarea'); ta.value = valor; ta.style.position = 'fixed'; ta.style.opacity = '0';
				document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done();
			} catch (e) { showToast(valor); }
		}
	}
	function guardarMiTarjeta() {
		if (P) { showToast('En la práctica no se guarda la tarjeta.'); return; }
		if (state.mtGuardando) { return; }
		var t = state.miTarjeta || (state.perfil && state.perfil.miTarjeta) || {};
		var f = state.mtForm || {};
		var num = String(f.numero != null ? f.numero : (t.numero || '')).replace(/\D/g, '');
		var mov = String(f.movil != null ? f.movil : (t.movil || '')).trim();
		var tit = String(f.titular != null ? f.titular : (t.titular || (state.perfil && state.perfil.nombre) || '')).trim();
		var banco = f.banco || t.banco || 'Transfermóvil';
		var moneda = f.moneda || t.moneda || 'CUP';
		state.mtErr = ''; state.mtOk = ''; state.mtConfirmBorrar = false;
		if (num.length !== 16) { state.mtErr = 'Escribe los 16 dígitos de tu tarjeta.'; render(); return; }
		var movDig = mov.replace(/\D/g, '');
		if (movDig && movDig.length < 8) { state.mtErr = 'Escribe un móvil válido (8 dígitos).'; render(); return; }
		if (tit.length < 2) { state.mtErr = 'Escribe el nombre del titular de la tarjeta.'; render(); return; }
		state.mtGuardando = true; render();
		api('mi-tarjeta', { numero: num, movil: mov, titular: tit, banco: banco, moneda: moneda }).then(function (res) {
			state.mtGuardando = false;
			var j = res && res.data;
			if (!j || !j.ok || !j.tarjeta) { state.mtErr = (j && j.message) || 'No se pudo guardar la tarjeta.'; render(); return; }
			state.miTarjeta = j.tarjeta; state.mtAt = Date.now();
			state.mtForm = { numero: j.tarjeta.numero || '', movil: j.tarjeta.movil || '', titular: j.tarjeta.titular || '', banco: j.tarjeta.banco || 'Transfermóvil', moneda: j.tarjeta.moneda || 'CUP' };
			state.mtOk = j.message || 'Tarjeta guardada.';
			if (state.perfil) { state.perfil.miTarjeta = j.tarjeta; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
			render();
		}).catch(function () { state.mtGuardando = false; state.mtErr = 'Sin conexión. Inténtalo otra vez.'; render(); });
	}
	function borrarMiTarjeta() {
		if (P) { showToast('En la práctica no se borra la tarjeta.'); return; }
		if (state.mtGuardando) { return; }
		state.mtGuardando = true; state.mtErr = ''; state.mtOk = ''; render();
		api('mi-tarjeta', { accion: 'borrar' }).then(function (res) {
			state.mtGuardando = false; state.mtConfirmBorrar = false;
			var j = res && res.data;
			if (!j || !j.ok || !j.tarjeta) { state.mtErr = (j && j.message) || 'No se pudo borrar la tarjeta.'; render(); return; }
			state.miTarjeta = j.tarjeta; state.mtAt = Date.now();
			state.mtForm = { numero: '', movil: '', titular: j.tarjeta.titular || '', banco: 'Transfermóvil', moneda: 'CUP' };
			state.mtOk = j.message || 'Tarjeta borrada.';
			if (state.perfil) { state.perfil.miTarjeta = j.tarjeta; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
			render();
		}).catch(function () { state.mtGuardando = false; state.mtErr = 'Sin conexión. Inténtalo otra vez.'; render(); });
	}
	// palla-historial-1712: Historial detallado de carreras con filtro de período y paginación
	function loadVale(id) {
		var record = { id: id, loading: true };
		state.histVale = record;
		api('historial?id=' + encodeURIComponent(id)).then(function (res) {
			record.vale = res.status === 200 && res.data.ok ? res.data.vale : null;
			record.error = res.data.message;
		}).catch(function () { record.error = 'Sin señal. Prueba otra vez.'; }).then(function () {
			record.loading = false;
			if (state.histVale === record && route().view === 'historial' && route().id === id) { render(); }
		});
	}

	function loadHistorialDetalle(periodo, append) {
		if (P || !state.token) { return; }
		var p = periodo || state.histPeriodo || 'mes';
		var nextPage = append && state.histDet ? ((state.histDet.page || 1) + 1) : 1;
		state.histPeriodo = p;
		if (append) { state.histDetMas = true; } else { state.histDetLoading = true; }
		render();
		api('historial?periodo=' + encodeURIComponent(p) + '&page=' + nextPage + '&limit=20').then(function (res) {
			state.histDetLoading = false; state.histDetMas = false; state.histDetAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) {
				if (append && state.histDet && Array.isArray(state.histDet.items)) {
					state.histDet = Object.assign({}, res.data, { items: state.histDet.items.concat(res.data.items || []) });
				} else {
					state.histDet = res.data;
				}
			}
			render();
		}).catch(function () { state.histDetLoading = false; state.histDetMas = false; render(); });
	}
	// palla-avisos-1712: Buzón de avisos (campanita)
	function normalizarDestinoAviso(dest) {
		if (!dest) { return ''; }
		if (dest === '#transferencias') { return '#transferir'; }
		if (dest === '#mi-cuenta') { return '#cuenta'; }
		return dest;
	}
	function syncAvisosBadge(noLeidos) {
		state.avisosNoLeidos = Math.max(0, +noLeidos || 0);
		if (state.perfil) { state.perfil.avisos_no_leidos = state.avisosNoLeidos; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
	}
	function loadAvisos() {
		if (P || !state.token) { return; }
		state.avisosLoading = true;
		api('avisos').then(function (res) {
			state.avisosLoading = false; state.avisosAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) {
				state.avisos = res.data;
				syncAvisosBadge(res.data.no_leidos);
			}
			render();
		}).catch(function () { state.avisosLoading = false; render(); });
	}
	function marcarAvisoLeido(id, todos, dest) {
		if (state.avisos && Array.isArray(state.avisos.items)) {
			state.avisos.items = state.avisos.items.map(function (it) {
				if (todos || String(it.id) === String(id)) { return Object.assign({}, it, { leido: true }); }
				return it;
			});
			var nl = state.avisos.items.filter(function (x) { return !x.leido; }).length;
			state.avisos.no_leidos = nl;
			syncAvisosBadge(nl);
		}
		if (!P && state.token) {
			api('avisos/leer', todos ? { todos: true } : { id: id }).then(function (res) {
				if (res.status === 200 && res.data && res.data.ok) {
					state.avisos = res.data;
					syncAvisosBadge(res.data.no_leidos);
					if (!dest) { render(); }
				}
			}).catch(function () {});
		}
		var target = normalizarDestinoAviso(dest);
		if (target) { go(target); } else { render(); }
	}
	function segPost(path, body, onOk) {
		if (P) { showToast('En la práctica no se cambia la cuenta.'); return; }
		if (state.segGuardando) { return; }
		state.segGuardando = true; state.segErr = ''; state.segOk = ''; render();
		api(path, { method: 'POST', body: body }).then(function (res) {
			state.segGuardando = false;
			var j = res && res.data;
			if (res.status >= 200 && res.status < 300 && j && j.ok) {
				if (j.cuenta && state.perfil) { state.perfil.cuenta = j.cuenta; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
				state.segOk = j.message || 'Guardado.';
				if (onOk) { onOk(j); }
				render();
			} else {
				state.segErr = (j && j.message) || 'No se pudo guardar.'; render();
			}
		}).catch(function () { state.segGuardando = false; state.segErr = 'Sin conexión. Inténtalo otra vez.'; render(); });
	}
	window.addEventListener('palla:carne-actualizado', function (ev) {
		var est = ev && ev.detail && ev.detail.estado;
		if (est && state.perfil) { state.perfil.carne = est; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
	});

	function subirFoto(file) {
		var T = window.PALLA_TEXTOS || {};
		if (!file) { return; }
		if (!/^image\/(jpeg|png|webp)$/.test(file.type || '')) { showToast('Solo fotos JPG, PNG o WebP.'); return; }
		state.perfilSubiendo = true; render();
		reducirFoto(file).then(function (f) {
			if (f.size > 5 * 1024 * 1024) { var eG = new Error('grande'); eG.msg = T.fotoGrande; throw eG; }
			var fd = new FormData(); fd.append('foto', f, f.name || 'perfil.jpg');
			return fetch(API + 'perfil/foto', { method: 'POST', headers: { 'X-Palla-Token': state.token }, body: fd, cache: 'no-store', credentials: 'omit' })
				.then(function (r) { return r.json().catch(function () { return {}; }); });
		}).then(function (j) {
			state.perfilSubiendo = false;
			if (!j || !j.ok) { var eS = new Error('subida'); eS.msg = (j && j.message) || T.fotoMal; throw eS; }
			state.perfilFoto = j.foto || ''; if (state.perfil) { state.perfil.foto = j.foto || ''; store.set(PFX + 'perfil', JSON.stringify(state.perfil)); }
			showToast(T.fotoLista || 'Foto puesta.');
		}).catch(function (e) { state.perfilSubiendo = false; showToast((e && e.msg) || T.fotoMal || 'No se pudo subir la foto.'); });
	}
	// mi-cuenta-1712: «Mi cuenta» (GET /palla/cuenta, libro de cuentas de la parte de Pa'llá). Sin señal: lo último guardado.
	function loadCuenta() {
		state.cuentaLoading = true;
		api('cuenta').then(function (res) {
			state.cuentaLoading = false; state.cuentaAt = Date.now();
			if (res.status === 200 && res.data && res.data.ok) { state.cuenta = res.data; store.set(PFX + 'cuenta', JSON.stringify(res.data)); }
			else { throw new Error('cuenta'); }
			render();
		}).catch(function () {
			state.cuentaLoading = false; state.cuentaAt = Date.now();
			var viejo = null;
			try { viejo = JSON.parse(store.get(PFX + 'cuenta') || 'null'); } catch (e) { viejo = null; }
			state.cuenta = state.cuenta && !state.cuenta.error ? state.cuenta : (viejo || { error: true });
			render();
		});
	}
	// mi-cuenta-1712: km por carretera tienda → cliente (OSRM, punto del cliente a ~100 m). Si solo hay línea recta, no se enseña.
	function ofertaKm() {
		if (!app.querySelector('[data-of-km-fila]') || !window.PallaVivo) { return; }
		var o = homeOffers()[0];
		if (!o || !o.dest || o.dest.length !== 2) { return; }
		state.ofKm = state.ofKm || {};
		if (state.ofKm[o.id] || state.ofKmPide === o.id) { return; }
		state.ofKmPide = o.id;
		window.PallaVivo.tramo('ofkm' + o.id, 'cycling').calc(null, storeGeo(), o.dest).then(function (res) {
			state.ofKmPide = 0;
			if (!res || !res.m || res.aprox) { return; }
			state.ofKm[o.id] = window.PallaVivo.km(res.m);
			var f = app.querySelector('[data-of-km-fila]'), k = app.querySelector('[data-of-km]');
			if (f && k && app.querySelector('[data-of-oferta="' + o.id + '"]')) { k.textContent = state.ofKm[o.id]; f.hidden = false; }
		}).catch(function () { state.ofKmPide = 0; });
	}
	function loadTarifas() {
		if (state.tarifasLoading) { return; }
		var cached = null;
		try { cached = JSON.parse(store.get('palla.tarifas') || 'null'); } catch (e) {}
		if (cached && cached.length) { state.tarifas = cached; }
		state.tarifasLoading = true;
		api('tarifas').then(function (res) {
			state.tarifasLoading = false;
			if (res.status === 200 && res.data && res.data.rows) {
				state.tarifas = res.data.rows;
				store.set('palla.tarifas', JSON.stringify(res.data.rows));
				render();
			}
		}).catch(function () { state.tarifasLoading = false; if (state.tarifas) { render(); } });
	}
	var lastView = '';
	function kitScrollPane() {
		var cvx = app && app.querySelector('.cvx');
		if (!cvx) { return null; }
		var kids = cvx.children, tabs = false, pane = null, i, el;
		for (i = 0; i < kids.length; i++) {
			el = kids[i];
			if (el.classList.contains('cvx-tabs')) { tabs = true; }
			if (!pane && (el.classList.contains('bx-main') || el.classList.contains('bici-money') || el.classList.contains('bx-radar') || el.classList.contains('bici-home') || el.classList.contains('cvx-main'))) { pane = el; }
		}
		return tabs ? pane : null;
	}
	function readKitScroll() {
		var pane = kitScrollPane();
		return { win: window.scrollY || window.pageYOffset || 0, pane: pane ? pane.scrollTop : 0 };
	}
	function writeKitScroll(pos) {
		window.scrollTo(0, (pos && pos.win) || 0);
		var pane = kitScrollPane();
		if (pane) { pane.scrollTop = (pos && pos.pane) || 0; }
	}
	window.addEventListener('palla:repaint', function () { render(); });
	function render() {
		if (window.PallaUI) { renderKit(); return; }
		var r = route(), html, sheet = '';
		if (state.blocked) { html = screenBlocked(); }
		else if (!state.hoy) {
			html = state.loading ? CARGA_HTML // 3.14.69.15: logo animado
				: '<main class="pl-closed"><h1>Sin conexión</h1><p>La primera vez hace falta señal para bajar tus carreras.</p><button type="button" class="pl-btn pl-btn--primary" data-act="retry">Probar otra vez</button>' + (C.whatsapp ? '<a class="pl-btn pl-btn--secondary" href="https://wa.me/' + esc(C.whatsapp) + '?text=' + encodeURIComponent('Hola, la app de mensajero de Pa\'llá no me carga.') + '" target="_blank" rel="noopener noreferrer">' + icon('mensaje') + 'Ayuda por WhatsApp</a>' : '') + '</main>';
		} else {
			var c = r.id ? findCarrera(r.id) : null;
			if (['carrera', 'entregado', 'problema', 'suelto', 'hora', 'pasar', 'franja'].indexOf(r.view) !== -1 && !c) { r.view = 'carreras'; }
			if (r.view === 'hora' || r.view === 'entregado') { r.view = 'carrera'; } // 3.14.86: ya no hay hoja de hora ni de cobro
			if (['carrera', 'entregado', 'problema', 'suelto', 'hora', 'pasar', 'franja'].indexOf(r.view) !== -1) {
				html = screenCarrera(c);
				if (r.view === 'entregado' && c.stage !== 'delivered') { sheet = sheetEntregado(c); }
				if (r.view === 'problema') { sheet = sheetProblema(c); }
				if (r.view === 'suelto' && c.stage === 'pickup') { sheet = sheetSuelto(c); }
				if (r.view === 'hora' && ['pickup', 'route', 'incident'].indexOf(c.stage) !== -1) { sheet = sheetHora(c); }
				if (r.view === 'pasar' && ['pickup', 'route'].indexOf(c.stage) !== -1) { sheet = sheetPasar(c); }
				if (r.view === 'franja' && C.botonFranja && ['pickup', 'route'].indexOf(c.stage) !== -1 && !c.eta) { sheet = sheetFranja(c); } // franja-defecto-1512
			} else if (r.view === 'dinero') { html = screenDinero(); }
			else if (r.view === 'ayuda') { html = screenAyuda(r.id); }
			else if (r.view === 'ajustes') { html = screenAjustes(); } // 3.14.83
			else { html = screenCarreras(); }
		}
		var view = r.view + '/' + r.id;
		var scroll = view === lastView ? readKitScroll() : { win: 0, pane: 0 };
		var top = state.hoy && !state.blocked ? alarmBar() + waitBar() : ''; // 3.14.69.15
		app.innerHTML = '<div class="pl-shell">' + (P ? practiceBar() : '') + top + html + '</div>'
			+ (sheet ? '<div class="pl-scrim" data-act="scrim"><div class="pl-sheet" role="dialog" aria-modal="true" aria-labelledby="pl-sheet-t">' + sheet + '</div></div>' : '')
			+ (state.toast ? '<div class="pl-toast" role="status">' + esc(state.toast) + '</div>' : '');
		writeKitScroll(scroll);
		lastView = view;
		mountCarreraMap();
		mountHomeMap(); // 3.14.197
		if (window.PallaUpdate && window.PallaUpdate.sync) { window.PallaUpdate.sync(); }
	}

	// palla-entrada-1712: lo escrito en «entrar-email» y «crear-cuenta» sobrevive a cada render (toast, error…).
	var ENT_IDS = { 'pl-usuario': 'usuario', 'pl-clave': 'clave', 'pl-nombre': 'nombre', 'pl-movil': 'movil', 'pl-email': 'email' };
	function entLeer() {
		state.ent = state.ent || {};
		Object.keys(ENT_IDS).forEach(function (id) { var x = document.getElementById(id); if (x) { state.ent[ENT_IDS[id]] = x.value; } });
	}
	function entReset() { state.entrarPaso = ''; state.codigo = ''; state.codigoMal = false; state.entErr = ''; state.registro = null; state.entrarAdmin = ''; }
	function entDentro(token) {
		store.set(PFX + 'k', token);
		state.ent = {}; entReset(); state.blocked = null; state.loading = true;
		if (['entrar', 'entrar-email', 'crear-cuenta'].indexOf(route().view) !== -1 && history.replaceState) { history.replaceState(null, '', location.pathname + location.search + '#carreras'); }
		render(); start();
	}
	app.addEventListener('input', function (e) { var k = e.target && ENT_IDS[e.target.id]; if (k) { state.ent = state.ent || {}; state.ent[k] = e.target.value; } });
	(function googleVuelta() { // vuelve de /palla/google/vuelta con ?google=motivo (si entró, trae #k= y lo coge el arranque de siempre)
		var gm = /[?&]google=([a-z]+)/.exec(location.search || '');
		if (!gm) { return; }
		var em = /[?&]email=([^&#]*)/.exec(location.search || '');
		var txt = { apagado: 'Google todavía no está listo. Entra con tu móvil.', nuevo: 'Ese Google aún no tiene cuenta. Créala con tu móvil.', movil: 'Entra con tu móvil y el código.' }[gm[1]] || 'No se pudo entrar con Google. Prueba otra vez.';
		if (gm[1] === 'nuevo' && em) { state.ent = { email: decodeURIComponent(em[1]) }; }
		if (history.replaceState) { history.replaceState(null, '', location.pathname + (location.hash || '')); }
		setTimeout(function () { showToast(txt); }, 400);
	})();

	// ------------------------------------------------------------ Eventos (un solo oyente para toda la app)
	app.addEventListener('click', function (e) {
		var link = e.target.closest('a[href^="#"]');
		if (link && (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) { return; }
		if (link && link.matches('[data-act="atras"], .pl-back, .pl-fm-back, .pl-x')) {
			e.preventDefault();
			if (state.blocked) { entReset(); }
			goBack(link.getAttribute('href'));
			return;
		}
		var el = e.target.closest('[data-act]');
		if (!el && link && /^#[a-z]/.test(link.getAttribute('href'))) {
			e.preventDefault();
			go(link.getAttribute('href'));
			return;
		}
		if (!el) { return; }
		var a = el.getAttribute('data-act'), r = route(), c = findCarrera(el.getAttribute('data-id') || r.id);
		if (a === 'scrim') { if (e.target === el) { goBack('#carrera/' + r.id); } return; }
		// 3.14.69.16: «Actualizar» ya no borra la pantalla: el botón gira y la lista se pone al día.
		if (a === 'refresh' && state.hoy && !state.blocked) { if (state.busy) { return; } state.busy = 'refresh'; render(); flush().then(load).then(function () { state.busy = ''; render(); }); return; }
		if (a === 'refresh' || a === 'retry') { state.blocked = null; state.loading = true; render(); start(); return; }
		// palla-entrada-1712: entrar con email/contraseña y crear cuenta atada al móvil (la entrada por código sigue igual, abajo).
		if (a === 'ver-clave') {
			var ci = document.getElementById(el.getAttribute('data-for') || 'pl-clave');
			if (ci) { var ver = ci.type === 'password'; ci.type = ver ? 'text' : 'password'; el.setAttribute('aria-pressed', ver ? 'true' : 'false'); }
			return;
		}
		if (a === 'olvide-clave') { entReset(); go('#crear-cuenta'); showToast('Pon tu móvil y una contraseña nueva. Te mandamos un código.'); return; }
		if (a === 'entrar-clave') {
			entLeer();
			var eu = (state.ent.usuario || '').trim(), ec = state.ent.clave || '';
			if (!eu || !ec) { state.entErr = 'Escribe tu email y tu contraseña.'; render(); return; }
			if (state.busy) { return; }
			state.busy = 'entrar'; state.entErr = ''; render();
			entrarPost('entrar/clave', { usuario: eu, clave: ec }).then(function (d) {
				state.busy = '';
				if (!d.ok || !d.token) { state.entErr = d.message || 'Email o contraseña mal. Prueba otra vez.'; render(); return; }
				entDentro(d.token);
			});
			return;
		}
		if (a === 'crear-cuenta') {
			entLeer();
			var rg = { nombre: (state.ent.nombre || '').trim(), telefono: (state.ent.movil || '').replace(/\D+/g, ''), email: (state.ent.email || '').trim(), clave: state.ent.clave || '' };
			if (rg.telefono.length > 8 && rg.telefono.indexOf('53') === 0) { rg.telefono = rg.telefono.slice(2); }
			var rgErr = rg.nombre.length < 2 ? 'Escribe tu nombre.' : (!/^5\d{7}$/.test(rg.telefono) ? 'Escribe tu móvil: 8 números, empieza por 5.' : (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(rg.email) ? 'Revisa el email.' : (rg.clave.length < 8 ? 'La contraseña necesita 8 letras o números como mínimo.' : '')));
			if (rgErr) { state.entErr = rgErr; render(); return; }
			if (state.busy) { return; }
			state.busy = 'crear'; state.entErr = ''; render();
			entrarPost('cuenta/codigo', rg).then(function (d) {
				state.busy = '';
				if (!d.ok && d.code !== 'admin' && d.code !== 'sin_sms') { state.entErr = d.message || 'No se pudo mandar el código.'; render(); return; }
				state.registro = rg; state.entrarTel = rg.telefono; state.codigo = ''; state.codigoMal = false; state.entrarPaso = 'codigo';
				state.entrarEmail = d.email_disponible; // palla-codigo-correo-1712
				if (!d.ok) { state.entrarAdmin = d.message; render(); return; }
				state.entrarAdmin = ''; state.entrarSms = !!d.sms; render(); showToast(d.canal === 'sms' ? 'Te llega por SMS.' : 'Te llega por WhatsApp.');
			});
			return;
		}
		if (a === 'codigo' || a === 'codigo-sms') {
			var tel = ((document.getElementById('pl-tel') || {}).value || '').replace(/\D+/g, '');
			if (tel.length < 8) { showToast('Escribe tu móvil: 8 números.'); return; }
			state.entrarTel = tel;
			entrarPost('entrar/codigo', { telefono: tel, canal: a === 'codigo-sms' ? 'sms' : 'whatsapp' }).then(function (d) {
				state.entrarEmail = d.email_disponible; // palla-codigo-correo-1712
				if (!d.ok) { if (d.code === 'admin' || d.code === 'sin_sms') { state.entrarAdmin = d.message; state.entrarPaso = 'codigo'; render(); return; } showToast(d.message || 'No se pudo mandar el código.'); return; }
				state.entrarAdmin = ''; state.entrarSms = !!d.sms; state.entrarPaso = 'codigo'; render(); showToast(d.canal === 'sms' ? 'Te llega por SMS.' : 'Te llega por WhatsApp.');
				var c = document.getElementById('pl-cod'); if (c) { c.focus(); }
			});
			return;
		}
		if (a === 'codigo-email') { // palla-codigo-correo-1712: «Mándamelo al correo» (entrar con móvil o crear cuenta)
			if (state.busy === 'correo') { return; }
			var pe;
			if (state.registro) { pe = entrarPost('cuenta/codigo', Object.assign({}, state.registro, { canal: 'email' })); }
			else {
				var telE = String(state.entrarTel || ((document.getElementById('pl-tel') || {}).value || '')).replace(/\D+/g, '');
				if (telE.length < 8) { showToast('Escribe tu móvil: 8 números.'); return; }
				state.entrarTel = telE;
				pe = entrarPost('entrar/codigo', { telefono: telE, canal: 'email' });
			}
			state.busy = 'correo';
			pe.then(function (d) {
				state.busy = '';
				if (!d.ok) {
					if (d.code === 'sin_email') { state.entrarEmail = false; }
					if (d.code === 'sin_email' || d.code === 'limit' || d.code === 'correo') { state.entrarAdmin = d.message; state.entrarPaso = 'codigo'; render(); return; }
					showToast(d.message || 'No se pudo mandar el correo.'); render(); return;
				}
				state.entrarEmail = true; state.entrarAdmin = ''; state.entrarPaso = 'codigo'; state.codigoMal = false; render();
				showToast('Te lo mandamos al correo' + (d.email ? ' (' + d.email + ')' : '') + '. Revisa también Spam.');
			});
			return;
		}
		if (a === 'entrar') {
			var cod = ((document.getElementById('pl-cod') || {}).value || '').replace(/\D+/g, '');
			if (cod.length !== 4) { showToast('El código tiene 4 números.'); return; }
			if (state.registro) { // palla-entrada-1712: el código confirma el móvil y crea la cuenta (email + contraseña) atada a él
				entrarPost('cuenta/crear', Object.assign({}, state.registro, { codigo: cod })).then(function (d) {
					if (d.ok && d.token) { entDentro(d.token); return; }
					if (['wrong', 'expired', 'tries'].indexOf(d.code) !== -1 || !d.code) { state.codigoMal = true; state.entrarPaso = 'codigo'; render(); return; }
					entReset(); state.entErr = d.message || 'No se pudo crear tu cuenta.'; state.entErrAt = Date.now(); go('#crear-cuenta');
				});
				return;
			}
			entrarPost('entrar', { telefono: state.entrarTel, codigo: cod }).then(function (d) {
				if (!d.ok || !d.token) { state.codigoMal = true; state.entrarPaso = 'codigo'; render(); return; }
				store.set(PFX + 'k', d.token); state.entrarPaso = ''; state.blocked = null; state.loading = true; render(); start();
			});
			return;
		}
		if (a === 'enlace') {
			var km = /k=([0-9a-f.]+)/i.exec((document.getElementById('pl-enlace') || {}).value || '');
			if (!km) { showToast('Ese no es un enlace de Pa\'llá.'); return; }
			store.set(PFX + 'k', km[1]); state.blocked = null; state.loading = true; render(); start(); return;
		}
		if (a === 'perfil-foto') { if (P) { showToast('En la práctica no se cambia la foto.'); return; } var inp = document.getElementById('pl-perfil-foto'); if (inp) { inp.value = ''; inp.click(); } return; } // palla-perfil-1712
		if (a === 'veh-tipo') { var tv = el.getAttribute('data-v') || 'moto'; state.vehForm = Object.assign({}, state.vehForm || {}, { tipo: tv, _dirty: true }); state.vehErr = ''; render(); return; }
		if (a === 'veh-foto-btn') { var vi = document.getElementById('pl-veh-foto'); if (vi) { vi.value = ''; vi.click(); } return; }
		if (a === 'veh-guardar') { guardarVehiculo(); return; }
		if (a === 'tr-copiar') { copiarDatoTransf(el.getAttribute('data-copy') || '', el.getAttribute('data-k') || ''); return; }
		if (a === 'tr-tarjeta') { state.transfForm = Object.assign({}, state.transfForm || {}, { tarjeta_id: el.getAttribute('data-v') || '', _dirty: true }); state.transfErr = ''; render(); return; }
		if (a === 'tr-foto-btn') { var ti = document.getElementById('pl-tr-foto'); if (ti) { ti.value = ''; ti.click(); } return; }
		if (a === 'tr-enviar') { enviarTransferencia(); return; }
		if (a === 'mt-copiar') { copiarMiTarjeta(el.getAttribute('data-copy') || ''); return; }
		if (a === 'mt-banco') { state.mtForm = Object.assign({}, state.mtForm || {}, { banco: el.getAttribute('data-v') || 'Transfermóvil', _dirty: true }); state.mtErr = ''; state.mtOk = ''; render(); return; }
		if (a === 'mt-moneda') { state.mtForm = Object.assign({}, state.mtForm || {}, { moneda: el.getAttribute('data-v') || 'CUP', _dirty: true }); state.mtErr = ''; state.mtOk = ''; render(); return; }
		if (a === 'mt-guardar') { guardarMiTarjeta(); return; }
		if (a === 'mt-borrar-pedir') { state.mtConfirmBorrar = true; state.mtErr = ''; state.mtOk = ''; render(); return; }
		if (a === 'mt-borrar-no') { state.mtConfirmBorrar = false; render(); return; }
		if (a === 'mt-borrar-si') { borrarMiTarjeta(); return; }
		if (a === 'hs-periodo') { var hp = el.getAttribute('data-v') || 'mes'; state.histPeriodo = hp; state.histDet = null; loadHistorialDetalle(hp, false); return; }
		if (a === 'hs-mas') { if (!state.histDetMas) { loadHistorialDetalle(state.histPeriodo || 'mes', true); } return; }
		if (a === 'av-abrir') { marcarAvisoLeido(el.getAttribute('data-id') || '', false, el.getAttribute('data-dest') || ''); return; }
		if (a === 'av-todos') { marcarAvisoLeido('', true, ''); return; }
		if (a === 'seg-clave') {
			var sf = state.segForm || {};
			segPost('seguridad/clave', { claveActual: sf.claveActual || '', claveNueva: sf.claveNueva || '', claveConfirmar: sf.claveConfirmar || '' }, function () {
				state.segForm = Object.assign({}, state.segForm || {}, { claveActual: '', claveNueva: '', claveConfirmar: '' });
			});
			return;
		}
		if (a === 'seg-correo') {
			var sf2 = state.segForm || {};
			var mail = sf2.correo != null ? sf2.correo : ((state.perfil && state.perfil.cuenta && state.perfil.cuenta.correoCompleto) || '');
			segPost('seguridad/correo', { correo: mail });
			return;
		}
		if (a === 'seg-google-off') { segPost('seguridad/google/desvincular', {}); return; }
		if (a === 'dtab') { state.dineroTab = el.getAttribute('data-tab') === 'hist' ? 'semana' : el.getAttribute('data-tab'); render(); return; }
		if (a === 'hist-retry') { state.hist = null; state.histDet = null; render(); return; }
		if (a === 'av-retry') { state.avisos = null; render(); return; }
		if (a === 'instalar-cerrar') { try { localStorage.setItem('palla_install_dismissed_v1', '1'); } catch (er) {} render(); return; }
		if (a === 'ios-hint-cerrar') { store.set(PFX + 'ios-hint', String(Date.now())); render(); return; }
		if (a === 'cojo') { claim(el.getAttribute('data-id')); return; }
		if (a === 'tecla') {
			var dig = String(state.codigo || '').replace(/\D/g, ''), key = el.getAttribute('data-n');
			state.codigoMal = false;
			state.codigo = key === 'b' ? dig.slice(0, -1) : (dig.length < 4 ? dig + key : dig);
			render(); return;
		}
		if (a === 'permiso') {
			state.permisos = state.permisos || { sonido: true, ubicacion: true, despierto: true };
			var pk = el.getAttribute('data-k');
			state.permisos[pk] = state.permisos[pk] === false;
			render(); return;
		}
		if (a === 'permisos-seguir' || a === 'permisos-no') {
			store.set('palla.permisos', '1');
			if (a === 'permisos-seguir') {
				var pr = state.permisos || {};
				if (pr.sonido !== false) { try { audioCtx(); setTimeout(honk, 150); } catch (eS) {} }
				if (pr.ubicacion !== false && navigator.geolocation) { navigator.geolocation.getCurrentPosition(function () {}, function () {}, { timeout: 8000 }); }
				if (pr.despierto !== false && navigator.wakeLock && navigator.wakeLock.request) { navigator.wakeLock.request('screen').catch(function () {}); }
			}
			render(); return;
		}
		if (a === 'ir-recoger') { var fid = state.fase && state.fase.id; state.fase = null; if (fid) { go('#carrera/' + fid); } return; }
		if (a === 'ir-algo' && c) { go('#algo/' + c.id); return; }
		if (a === 'algo-problema' && c) { go('#problema/' + c.id); return; }
		if (a === 'algo-pasar' && c) { go('#pasar/' + c.id); return; }
		if (a === 'algo-no' && c) { go(c.stage === 'pickup' ? '#suelto/' + c.id : '#problema/' + c.id); return; }
		if (a === 'motivo-fila') { state.form = state.form || {}; state.form.motivo = el.getAttribute('data-v'); state.form.err = ''; render(); return; }
		if (a === 'cobrar-metodo') { state.form = state.form || {}; state.form.como = el.getAttribute('data-v'); render(); return; }
		if (a === 'confirmar-cobro' && c) {
			var mny = c.money || {}, como = (state.form && state.form.como) || (mny.transfer ? 'transferencia' : 'efectivo');
			state.ultimaCarrera = c;
			state.cobro = { id: c.id, efectivo: !mny.prepaid && como !== 'transferencia', fee: mny.feeText || '' };
			var pedidoComo = mny.transfer ? 'transferencia' : 'efectivo';
			if (!mny.prepaid && como !== pedidoComo) {
				var prod = mny.products || {};
				withGeo(function (g) { act(c, 'entregado', Object.assign({ otra: 1, usd: prod.USD || 0, cup: prod.CUP || 0, eur: prod.EUR || 0, como: como }, g)); });
				return;
			}
			entregarYa(c); return;
		}
		if (a === 'hecho-seguir') { state.cobro = null; go('#carreras'); return; }
		if (a === 'pasar-a' && el.getAttribute('data-v')) {
			state.form = state.form || {}; state.form.to = el.getAttribute('data-v'); state.form.err = '';
			try {
				var rec = JSON.parse(store.get(PFX + 'recientes') || '[]');
				rec = [String(state.form.to)].concat(rec.filter(function (x) { return String(x) !== String(state.form.to); })).slice(0, 8);
				store.set(PFX + 'recientes', JSON.stringify(rec));
			} catch (eR) {}
			render(); return;
		}
		if (a === 'compa-tab') { state.compaTab = el.getAttribute('data-v'); render(); return; }
		if (a === 'chip') {
			var z = el.getAttribute('data-zona');
			var zs = (state.zonasDraft || ((state.hoy && state.hoy.disp && state.hoy.disp.zonas) || [])).slice();
			var iZ = zs.indexOf(z);
			if (iZ === -1) { zs.push(z); } else { zs.splice(iZ, 1); }
			state.zonasDraft = zs; render(); return;
		}
		if (a === 'solo') { state.soloDraft = !(el.getAttribute('aria-pressed') === 'true'); render(); return; }
		if (a === 'muni') { state.muniAbierto = state.muniAbierto === el.getAttribute('data-v') ? '' : el.getAttribute('data-v'); render(); return; }
		if (a === 'tarifa-borrar') { state.tarifaQ = ''; render(); return; }
		if (a === 'sesion-preguntar') { state.confirmarSalir = true; try { history.pushState({ plDlg: 1 }, '', location.href); } catch (eD) {} render(); return; } // qa-1712: Atrás = «Ahora no»
		if (a === 'sesion-no') { state.confirmarSalir = false; if (history.state && history.state.plDlg) { history.back(); } render(); return; }
		if (a === 'sesion-si') {
			store.set(PFX + 'k', null); store.set(PFX + 'hoy', null);
			loadSequence++; state.token = ''; state.hoy = null; state.histVale = null; state.histDet = null; state.pushDevice = null; state.seenPasses = [];
			state.confirmarSalir = false;
			state.blocked = { code: 'palla_nolink', message: '' }; state.entrarPaso = ''; render(); return;
		}
		if (a === 'probar') { location.href = location.pathname + '?practica=1'; return; }
		if (a === 'v2-sonido') { honkNow(); showToast('Así suena una carrera nueva.'); return; }
		if (a === 'v2-cancelar') { stopPending(); go('#carreras'); return; }
		if (a === 'p-salir') { location.href = location.pathname; return; }
		if (a === 'cuando' && c) { showToast(c.when || 'La hora la confirma la tienda.'); return; }
		// 3.14.197
		if (a === 'ver-oferta') { state.verInicio = false; if (location.hash === '#carreras' || location.hash === '') { render(); } else { go('#carreras'); } return; } // palla-oferta-vivo-1812
		if (a === 'rechazar') { state.skip = state.skip || {}; state.skip[el.getAttribute('data-id')] = 1; render(); return; } // solo en este teléfono
		if (a === 'hoja-inicio') { state.hojaInicio = !state.hojaInicio; render(); return; }
		if (a === 'centrar-inicio') { if (window.PallaMapa && hmap.box) { window.PallaMapa.centrar(hmap.box, hmap.me); } if (!hmap.me) { showToast('Buscando tu ubicación…'); } return; }
		if (a === 'sim-start') { if (state.hoy && (state.hoy.tester || P)) { simStart(); } return; }
		if (a === 'sim-accept') { if (state.sim) { simAccept(false); } return; }
		if (a === 'sim-lose') { if (state.sim) { simAccept(true); } return; }
		if (a === 'sim-pickup') { if (state.sim) { simSet('pickup'); } return; }
		if (a === 'sim-route') { if (state.sim) { simSet('route'); } return; }
		if (a === 'sim-done') { if (state.sim) { simSet('done'); } return; }
		if (a === 'sim-end') { simClearTimers(); state.sim = null; render(); return; }
		if (a === 'disp-on') { unlockSound(); dispSave({ on: true }, function () { checkPushDevice(true); showToast('Ya estás disponible.'); pollSoon(); }); return; } // 3.14.83
		if (a === 'disp-off') { dispSave({ on: false }, function () { showToast('Desconectado: no te llegan carreras.'); }); return; }
		if (a === 'ajustes-guardar') {
			var zs = state.zonasDraft || Array.prototype.map.call(app.querySelectorAll('[data-zona]:checked'), function (x) { return x.value; });
			var soloBtn = document.getElementById('pl-solo');
			var solo = state.soloDraft != null ? !!state.soloDraft : !!(soloBtn && (soloBtn.checked || soloBtn.getAttribute('aria-pressed') === 'true'));
			dispSave({ zonas: zs, solo: solo, hasta: (document.getElementById('pl-hasta') || {}).value || '' }, function () { state.zonasDraft = null; state.soloDraft = null; showToast('Guardado.'); go('#ayuda'); });
			return;
		}
		if (a === 'en-camino-tienda' && c) { act(c, 'en_camino_tienda'); return; }
		if (a === 'depositar-preguntar') {
			var dc = c || findCarrera(el.getAttribute('data-id')) || state.ultimaCarrera;
			if (dc) {
				var amt = dc.depositAmountText || (dc.money && dc.money.bring) || '';
				state.confirmarDeposito = { id: dc.id, number: dc.number, amount: amt || 'el dinero' };
				render();
			}
			return;
		}
		if (a === 'depositar-no') { state.confirmarDeposito = null; render(); return; }
		if (a === 'depositar-si') {
			var dep = state.confirmarDeposito;
			var dc2 = dep ? (findCarrera(dep.id) || state.ultimaCarrera) : c;
			state.confirmarDeposito = null;
			if (dc2) { act(dc2, 'depositar_dinero'); } else { render(); }
			return;
		}
		if (a === 'recogi' && c) { act(c, 'recogi'); return; }
		if (a === 'llegue' && c) { act(c, 'llegue'); return; } // 3.14.71.2
		if (a === 'en-tienda' && c) { act(c, 'en_tienda'); return; } // seguimiento-vivo-1712
		if (a === 'pv-centrar') { if (vmap.ctrl) { vmap.ctrl.centrar(); } return; }
		if (a === 'push-on') { store.set(PFX + 'push-no', null); pushOn(); return; }
			if (a === 'permisos-todos') { if (NATIVE && typeof NATIVE.requestAllPermissions === 'function') { try { NATIVE.requestAllPermissions(); } catch (e) {} } return; }
		if (a === 'push-no') { store.set(PFX + 'push-no', '1'); render(); return; }
		if (a === 'push-off') { pushOff(); return; }
		if (a === 'snd-on') { audioCtx(); setTimeout(function () { honk(); render(); }, 150); showToast('🔊 Sonido activado: suena cuando salga una carrera libre (con la app abierta).'); return; }
		if (a === 'wait-on') { waitOn(); return; }
		if (a === 'wait-off') { waitOff(); return; }
		if (a === 'alarm-ver') { e.preventDefault(); state.alarm = null; alarmStop(); go('#carreras'); return; }
		if (a === 'push-local') { pushLocal(); return; }
		if (a === 'push-test') { pushTest(); return; }
		if (a === 'suelto' && c) { act(c, 'suelto'); return; }
		if (a === 'pasar' && c) {
			if (!state.form.to) { state.form.err = 'Elige a quién se la pasas.'; render(); return; }
			passCall('pasar', { order: c.id, to: state.form.to }, 'pasar-' + c.id, function () { go('#carrera/' + c.id, true); }); return;
		}
		if (a === 'pase-cancelar' && c) { passCall('pase', { order: c.id, decision: 'cancelar' }, 'pase-' + c.id, function () { render(); }); return; }
		if (a === 'pase-si' || a === 'pase-no') {
			var pid = el.getAttribute('data-id');
			passCall('pase', { order: pid, decision: a === 'pase-si' ? 'acepto' : 'no' }, 'pase-' + pid, function (d) {
				if (state.hoy) { state.hoy.pases = (state.hoy.pases || []).filter(function (x) { return String(x.id) !== String(pid); }); }
				if (d.result === 'pass_accepted') { go('#carrera/' + pid); }
			}); return;
		}
		if (a === 'franja-abrir' && c) { go('#franja/' + c.id); return; } // franja-defecto-1512
		if (a === 'franja' && c) { var fv = el.getAttribute('data-v') || ''; if (fv) { act(c, 'hora', { texto: fv }, 'hora'); } return; }
		if (a === 'hora' && c) {
			var t = horaElegida();
			if (!t) { state.form.err = state.form.hora === 'otra' ? 'Pon la hora.' : 'Elige a qué hora lo entregas.'; render(); return; }
			act(c, 'hora', { texto: t }, 'hora'); return;
		}
		// 3.14.86: «Entregado» de un toque (cobra lo del vale). Se manda a los 5 s; antes, «Deshacer» lo para.
		if (a === 'entregar' && c) {
			var mm = c.money || {};
			if (cifraFalta(mm)) { showToast('El vale no dice cuánto cobrar. Llama a la tienda antes de entregarlo.'); return; }
			entregarYa(c); return;
		}
		if (a === 'hoja') { state.hoja = !state.hoja; render(); return; } // 3.14.102: sube o baja la tarjeta
		if (a === 'centrar') { if (window.PallaMapa && cmap.box) { window.PallaMapa.centrar(cmap.box, cmap.me); } if (!cmap.me) { showToast('Buscando tu ubicación…'); } return; }
		if (a === 'deshacer') { if (state.pend) { clearTimeout(state.pend.t); state.pend = null; } showToast('No se marcó. Sigue en camino.'); return; }
		if (a === 'entregado' && c) {
			var plan = payPlan(c);
			if (!plan.ok) { state.form.err = 'Escribe cuánto cobraste de los productos.'; render(); return; }
			// 3.14.69.17: con el «Entregado» va el GPS (la puerta del cliente) para que la próxima vez «Ir» llegue exacto.
			state.busy = 'entregado-' + c.id; render();
			withGeo(function (g) { state.busy = ''; act(c, 'entregado', Object.assign({}, plan.payload, g)); }); return;
		}
		if (a === 'problema' && c) {
			var f = state.form;
			if (!f.motivo) { f.err = 'Elige qué pasó.'; render(); return; }
			if (f.motivo === 'otro' && (f.texto || '').trim().length < 3) { f.err = 'Escribe en una frase qué pasó.'; render(); return; }
			act(c, 'problema', { motivo: f.motivo, texto: f.texto || '' }); return;
		}
		if (a === 'p-senal' && P) {
			P.setOnline(!P.online);
			if (P.online) { showToast('Volvió la señal: la app manda sola lo que quedó guardado.'); flush().then(load); } else { state.offline = true; showToast('Sin señal (práctica). Sigue trabajando: lo que toques queda guardado.'); }
			return;
		}
		if (a === 'p-reset' && P) {
			if (!window.confirm('¿Empezar la práctica de nuevo? Se borra lo que hiciste.')) { return; }
			P.reset();
			Q.all().then(function (l) { return Promise.all((l || []).map(function (x) { return Q.del(x.cid); })); }).then(function () { state.queue = []; state.hoy = null; state.done = {}; state.offline = false; go('#carreras', true); load(); });
			return;
		}
		if (a === 'copiar') {
			var t = el.getAttribute('data-text');
			var done = function () { showToast('Copiado: «' + t + '». Pégalo en WhatsApp.'); };
			if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(done, function () { showToast(t); }); } else { showToast(t); }
		}
	});
	// 3.14.107: «Desliza para entregar». Al llegar al final se marca (con el GPS de la puerta); si suelta antes, vuelve.
	function entregarYa(c) {
		var mm = c.money || {};
		if (cifraFalta(mm)) { showToast('El vale no dice cuánto cobrar. Llama a la tienda antes de entregarlo.'); render(); return; }
		if (state.busy) { return; }
		if (navigator.vibrate) { try { navigator.vibrate(30); } catch (e) {} }
		state.busy = 'entregado-' + c.id; render();
		withGeo(function (g) { state.busy = ''; act(c, 'entregado', g); });
	}
	var drag = null;
	app.addEventListener('pointerdown', function (e) {
		var s = e.target.closest('[data-swipe]'); if (!s) { return; }
		var k = s.querySelector('.cvx-swipe__bola, .pl-swipe-knob'); if (!k) { return; }
		drag = { s: s, k: k, x0: e.clientX, max: s.offsetWidth - k.offsetWidth - 8 };
		try { s.setPointerCapture(e.pointerId); } catch (er) {}
	});
	app.addEventListener('pointermove', function (e) {
		if (!drag) { return; }
		var dx = Math.max(0, Math.min(drag.max, e.clientX - drag.x0));
		drag.k.style.transform = 'translateX(' + dx + 'px)'; drag.s.style.setProperty('--p', (dx / drag.max).toFixed(2));
	});
	function dragEnd(e) {
		if (!drag) { return; }
		var d = drag, dx = Math.max(0, Math.min(d.max, e.clientX - d.x0)); drag = null;
		if (dx >= d.max * 0.85) { var c = findCarrera(d.s.getAttribute('data-id')); if (c) { state.ultimaCarrera = c; entregarYa(c); return; } }
		d.k.style.transform = ''; d.s.style.setProperty('--p', '0');
	}
	app.addEventListener('pointerup', dragEnd);
	app.addEventListener('pointercancel', dragEnd);
	// Pequeña vibración al tocar los botones principales (sensación de app cuidada).
	app.addEventListener('click', function (e) { if (e.target.closest('.pl-btn--primary, .pl-fm-round') && navigator.vibrate) { try { navigator.vibrate(12); } catch (er) {} } }, true);
	window.PALLA_SWIPE = function (id) { var c = findCarrera(id); if (c) { entregarYa(c); } }; // para el simulador
	// 3.14.102: deslizar la tarjeta hacia arriba la abre y hacia abajo la cierra (como Uber). Tocar la rayita también.
	var swipe = null;
	app.addEventListener('touchstart', function (e) { var s = e.target.closest('[data-hoja]'); swipe = s ? { y: e.touches[0].clientY, top: s.scrollTop } : null; }, { passive: true });
	app.addEventListener('touchend', function (e) {
		if (!swipe || !e.changedTouches.length) { return; }
		var dy = e.changedTouches[0].clientY - swipe.y, top = swipe.top; swipe = null;
		if (dy < -45 && !state.hoja) { state.hoja = true; render(); }
		else if (dy > 45 && state.hoja && top <= 0) { state.hoja = false; render(); }
	}, { passive: true });
	app.addEventListener('change', function (e) {
		var el = e.target, a = el.getAttribute('data-act');
		if (el.id === 'pl-perfil-foto') { subirFoto(el.files && el.files[0]); return; } // palla-perfil-1712
		if (el.id === 'pl-tr-foto') {
			var tf = el.files && el.files[0];
			if (!tf) { return; }
			if (tf.type && !/image\/(jpeg|png|webp)/.test(tf.type)) { state.transfErr = 'Solo capturas JPG, PNG o WebP.'; render(); return; }
			state.transfFile = tf; state.transfErr = ''; state.transfOk = '';
			try { state.transfPreview = URL.createObjectURL(tf); } catch (eTr) {}
			render(); return;
		}
		if (el.id === 'pl-veh-foto') {
			var vf = el.files && el.files[0];
			if (!vf) { return; }
			if (vf.type && !/image\/(jpeg|png|webp)/.test(vf.type)) { state.vehErr = 'Solo fotos JPG, PNG o WebP.'; render(); return; }
			state.vehFile = vf; state.vehErr = '';
			try { state.vehPreview = URL.createObjectURL(vf); } catch (eV) {}
			render(); return;
		}
		if (a === 'pay') { state.form = { pay: el.value }; render(); }
		if (a === 'como') { state.form.como = el.value; updateBring(); }
		if (a === 'p-evento' && P && el.value) { showToast(P.event(el.value)); el.value = ''; load(); return; }
		if (a === 'pasar-a') { state.form = { to: el.value }; render(); return; }
		if (a === 'hora-op') { state.form = { hora: el.value, dia: state.form.dia, hhmm: state.form.hhmm }; render(); return; }
		if (el.getAttribute('data-f') === 'dia') { state.form.dia = el.value; return; }
		if (a === 'motivo') { state.form.motivo = el.value; state.form.err = ''; draftSave(); render(); }
		if (a === 'busca-tarifa') { clearTimeout(state.tarifaRecT); tarifaReciente(); } // qa-1712 (sin repintar: el change llega en el blur del repintado)
	});
	function tarifaReciente() {
		var rows = state.tarifas || (C && C.tarifas) || [];
		var hit = window.PallaUI && window.PallaUI.tarifaHit ? window.PallaUI.tarifaHit(rows, state.tarifaQ || '') : null;
		if (!hit || String(state.tarifaQ || '').trim().length < 3) { return false; }
		var top = state.tarifaRecientes && state.tarifaRecientes[0];
		if (top && top.z === hit.z && top.m === hit.m) { return false; }
		state.tarifaRecientes = [hit].concat((state.tarifaRecientes || []).filter(function (r) { return !(r.z === hit.z && r.m === hit.m); })).slice(0, 6);
		try { store.set('palla.tarifas.rec', JSON.stringify(state.tarifaRecientes)); } catch (eT) {}
		return true;
	}
	app.addEventListener('input', function (e) {
		var mk = e.target.getAttribute('data-mt'); if (mk) { state.mtForm = Object.assign({}, state.mtForm || {}, { _dirty: true }); state.mtForm[mk] = e.target.value; return; }
		var tk = e.target.getAttribute('data-tr'); if (tk) { state.transfForm = Object.assign({}, state.transfForm || {}, { _dirty: true }); state.transfForm[tk] = e.target.value; return; }
		var dk = e.target.getAttribute('data-veh'); if (dk) { state.vehForm = Object.assign({}, state.vehForm || {}, { _dirty: true }); state.vehForm[dk] = e.target.value; return; }
		var sk = e.target.getAttribute('data-seg'); if (sk) { state.segForm = Object.assign({}, state.segForm || {}); state.segForm[sk] = e.target.value; return; }
		var act = e.target.getAttribute('data-act');
		if (act === 'busca-tarifa' || act === 'busca-compa') {
			if (act === 'busca-tarifa') {
				state.tarifaQ = e.target.value;
				clearTimeout(state.tarifaRecT); // qa-1712: a «Recientes» va lo buscado al parar de escribir (no «C», «Co», «Cot»…)
				state.tarifaRecT = setTimeout(function () {
					if (!tarifaReciente() || route().view !== 'tarifas') { return; }
					var inp = document.getElementById('pl-tarifa'), foco = document.activeElement === inp, at = inp ? inp.selectionStart : 0;
					render();
					var again = foco && document.getElementById('pl-tarifa');
					if (again) { again.focus(); try { again.setSelectionRange(at, at); } catch (eF2) {} }
				}, 1500);
			} else { state.buscaCompa = e.target.value; }
			var pos = e.target.selectionStart, id = e.target.id;
			render();
			var again = id && document.getElementById(id);
			if (again) { again.focus(); try { again.setSelectionRange(pos, pos); } catch (eF) {} }
			return;
		}
		var k = e.target.getAttribute('data-f');
		if (!k) { return; }
		state.form[k] = e.target.value; state.form.err = '';
		draftSave();
		updateBring();
	});
	// 3.14.86 (Ernesto: «que no se pierda información si necesita escribir algo»): lo escrito en una hoja (problema, pasar…)
	// queda guardado en el teléfono al momento y vuelve si se cierra la app o se va a otra pantalla. Se borra al mandarlo.
	function draftKey() { var r = route(); return r.view + '/' + r.id; }
	function draftSave() { try { store.set(PFX + 'borrador', JSON.stringify({ k: draftKey(), f: state.form })); } catch (e) {} }
	function draftLoad() {
		var d = null; try { d = JSON.parse(store.get(PFX + 'borrador') || 'null'); } catch (e) {}
		if (d && d.k === draftKey() && d.f && !Object.keys(state.form).length) { state.form = d.f; state.form.err = ''; }
	}
	function draftClear() { store.set(PFX + 'borrador', null); }
	function updateBring() {
		var r = route(), c = findCarrera(r.id), box = document.getElementById('pl-bring');
		if (c && box && r.view === 'entregado') { box.innerHTML = bringNote(c); }
	}
	// qa-1712: Atrás con «¿Cerrar sesión?» abierto lo cierra (sin cambiar de pantalla ni cerrar la sesión).
	window.addEventListener('popstate', function () { if (state.confirmarSalir && !(history.state && history.state.plDlg)) { state.confirmarSalir = false; render(); } });
	function routeChanged() {
		backPending = false;
		state.confirmarSalir = false;
		var km = /(?:^#|&)k=([0-9a-f.]+)/i.exec(location.hash || '');
		if (km) { store.set(PFX + 'k', km[1]); location.replace(location.pathname + location.search); return; }
		var view = route().view;
		if (state.blocked && (!location.hash || ['entrar', 'entrar-email', 'crear-cuenta'].indexOf(view) !== -1)) {
			var keepErr = Date.now() - (state.entErrAt || 0) < 1500 ? state.entErr : '';
			entReset(); state.entErr = keepErr;
		}
		if (['entregado', 'problema', 'suelto', 'hora', 'pasar'].indexOf(view) === -1) { state.form = {}; } else { draftLoad(); }
		render();
	}
	window.addEventListener('hashchange', routeChanged);
	window.addEventListener('online', function () { flush().then(load); });
	// 3.14.201: al salir de la app, Chrome guarda una «foto» de la última pantalla (p. ej. «Mis zonas») y la enseña un instante
	// al volver a abrirla, antes de cargar. Al ocultarse se tapa con la pantalla de carga nueva; al volver (o al restaurarse) se quita.
	(function () {
		var tapa = null;
		function tapar() { if (tapa || !document.body) { return; } tapa = document.createElement('div'); tapa.id = 'pl-tapa-carga'; tapa.setAttribute('aria-hidden', 'true'); tapa.innerHTML = CARGA_HTML; document.body.appendChild(tapa); }
		function destapar() { if (tapa) { tapa.remove(); tapa = null; } }
		document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') { tapar(); } else { destapar(); } });
		window.addEventListener('pagehide', tapar);
		window.addEventListener('pageshow', destapar);
	})();
	document.addEventListener('visibilitychange', function () {
		clearTimeout(poll.timer);
		if (document.visibilityState === 'visible' && state.token) { poll.lastTouch = Date.now(); lockScreen(); flush().then(load).then(pollSoon, pollSoon); } // al volver, se mira enseguida
	});
	// palla-refresco-sonido-1812: refresco inmediato (push, foco, volver a la app). Como mucho uno cada 1,5 s.
	var refrescoUlt = 0;
	function refrescarYa() {
		if (P || !state.token || document.visibilityState === 'hidden') { return; }
		var ahora = Date.now();
		if (ahora - refrescoUlt < 1500) { return; }
		refrescoUlt = ahora;
		poll.lastTouch = ahora;
		clearTimeout(poll.timer);
		flush().then(load).then(pollSoon, pollSoon);
	}
	window.addEventListener('focus', refrescarYa);
	window.addEventListener('pageshow', refrescarYa);
	// 11-dic (datos y batería): solo con la página a la vista. Cada 30 s mientras hay carreras libres, está Disponible o
	// tocó algo hace poco; si lleva 5 min sin tocar nada y no hay nada libre, cada 60 s. Sin señal: 60 s, luego 120 s.
	var poll = { timer: 0, lastTouch: Date.now(), fails: 0 };
	function pollDelay() {
		if (state.offline || poll.fails) { return poll.fails >= 2 ? 120000 : 60000; }
		if (!P && route().view === 'cuenta') { return 6000; }
		var h = state.hoy || {}, libre = (h.ofertas || []).length > 0, disp = !!(h.disp && h.disp.on);
		var idle = Date.now() - poll.lastTouch > 5 * 60000;
		// palla-oferta-vivo-1812 (Pedri 18-dic): con la app a la vista y disponible, sin carrera en curso, se mira cada 6 s
		// (las carreras libres duran a veces menos de 30 s). En segundo plano no se consulta; sin señal, como antes.
		if (!P && document.visibilityState === 'visible' && (libre || state.pending || state.notYet)) { return 3000; }
		if (!P && document.visibilityState === 'visible' && (disp || route().view === 'carreras')) { return 6000; }
		return idle && !libre && !disp && !waiting() ? 60000 : 30000;
	}
	function pollOk() { poll.fails = 0; }
	function pollFail() { poll.fails++; }
	function pollSoon() { clearTimeout(poll.timer); poll.timer = setTimeout(pollTick, pollDelay()); }
	function pollTick() {
		// 3.14.69.15: «Esperando carreras» se apaga solo a las 4 h (batería).
		if (waiting() && Date.now() - Number(store.get(PFX + 'espera-desde') || 0) > 4 * 3600000) { waitOff(); render(); }
		var v = route().view;
		if (document.visibilityState === 'visible' && state.token && !state.blocked && ['entregado', 'problema', 'suelto', 'hora', 'pasar'].indexOf(v) === -1) {
			flush().then(load).then(pollSoon, pollSoon);
		} else { pollSoon(); }
	}
	document.addEventListener('pointerdown', function () { poll.lastTouch = Date.now(); }, true);
	pollSoon();

	// ------------------------------------------------------------ Arranque
	function getToken() {
		if (P) { return Promise.resolve('practica'); }
		var m = /(?:^#|&)k=([0-9a-f.]+)/i.exec(location.hash || '');
		if (m) {
			store.set(PFX + 'k', m[1]);
			if (history.replaceState) { history.replaceState(null, '', location.pathname + location.search + '#carreras'); }
			return Promise.resolve(m[1]);
		}
		var saved = store.get(PFX + 'k');
		if (saved) { return Promise.resolve(saved); }
		// Con la sesión de WordPress abierta (mensajero que ya entró en la web).
		return fetch(C.session || '/palla/sesion', { headers: { 'X-Palla': '1', 'Accept': 'application/json' }, credentials: 'include', cache: 'no-store' })
			.then(function (r) { return r.json(); })
			.then(function (d) { if (d && d.token) { store.set(PFX + 'k', d.token); return d.token; } if (d && d.message) { state.blocked = { code: d.code, message: d.message }; } return ''; })
			.catch(function () { return ''; });
	}

	function entrarPost(path, body) {
		return fetch(API + path, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'omit', cache: 'no-store' })
			.then(function (r) { return r.json(); }).catch(function () { return { ok: false, message: 'Sin señal. Prueba otra vez.' }; });
	}

	function start() {
		return getToken().then(function (token) {
			state.token = token;
			nativeToken(token); // 3.14.69.18: la app de Android se conecta a los avisos con este enlace
			if (!token) {
				if (!state.blocked) { state.blocked = { code: 'palla_nolink', message: 'Entra con tu móvil y un código.' }; }
				state.loading = false; render(); return;
			}
			return Q.all().then(function (l) { state.queue = l || []; return flush(); }).then(load);
		});
	}

	if ('serviceWorker' in navigator && C.sw && location.protocol === 'https:') {
		// palla-refresco-sonido-1812: el SW avisa a la app abierta cuando llega un push (o se toca el aviso) → se mira enseguida.
		navigator.serviceWorker.addEventListener('message', function (e) {
			if (e.data && e.data.type === 'palla-push') {
				if (e.data.click && e.data.url) { try { var h = new URL(e.data.url, location.href).hash; if (h && h !== location.hash) { location.hash = h; } } catch (x) {} }
				refrescarYa();
			}
		});
	}
	iniciarActualizacionPwa();
	function iniciarActualizacionPwa() {
		var UPD_KEY = 'palla.sw.updated';
		var reloading = false;
		var pending = null;
		var demo = /(?:^|[?&])demo_update=1(?:&|$)/.test(location.search || '');
		function toastCorto(text) {
			state.toast = String(text || '');
			clearTimeout(toastTimer);
			toastTimer = setTimeout(function () { state.toast = ''; render(); pintarAvisoUpdate(); }, 2000);
			render();
			pintarAvisoUpdate();
		}
		try {
			if (sessionStorage.getItem(UPD_KEY) === '1') {
				sessionStorage.removeItem(UPD_KEY);
				setTimeout(function () { toastCorto('Pa\'llá se actualizó'); }, 0);
			}
		} catch (eUpd) {}
		function escribiendo() {
			var el = document.activeElement;
			if (!el) { return false; }
			var tag = (el.tagName || '').toLowerCase();
			return tag === 'input' || tag === 'textarea' || tag === 'select' || !!el.isContentEditable;
		}
		function modalAbierto() {
			return !!(document.querySelector('dialog[open], .pl-sheet, .pl-scrim, .cvx-dialog, [aria-modal="true"]'));
		}
		function carreraActiva() {
			var r = route();
			if (['carrera', 'entregado', 'problema', 'suelto', 'pasar', 'pedido', 'cobrar', 'algo', 'esperando'].indexOf(r.view) !== -1) { return true; }
			var list = (state.hoy && state.hoy.carreras) || [];
			for (var i = 0; i < list.length; i++) {
				if (list[i] && ['pickup', 'route', 'incident'].indexOf(list[i].stage) !== -1) { return true; }
			}
			return false;
		}
		function ocupado() { return carreraActiva() || escribiendo() || modalAbierto(); }
		var avisoOculto = false;
		function pintarAvisoUpdate() {
			var old = document.getElementById('palla-update');
			if (old) { old.parentNode.removeChild(old); }
			if (!pending && !demo) { return; }
			if (!demo && !ocupado() && pending) { return; }
			if (avisoOculto && !demo) { return; }
			var bar = document.createElement('div');
			bar.id = 'palla-update';
			bar.className = 'palla-update';
			bar.setAttribute('role', 'status');
			bar.innerHTML = '<p>Nueva versión de Pa\'llá lista</p><button type="button" data-act="palla-update">Actualizar</button><button type="button" class="palla-update__cerrar" data-act="palla-update-cerrar" aria-label="Cerrar aviso">×</button>';
			document.body.appendChild(bar);
		}
		function aplicar(worker) {
			try { sessionStorage.setItem(UPD_KEY, '1'); } catch (e) {}
			if (worker) { try { worker.postMessage({ type: 'PALLA_SKIP_WAITING' }); } catch (e2) {} }
			if (!reloading) {
				reloading = true;
				setTimeout(function () { location.reload(); }, 250);
			}
		}
		function ofrecer(reg) {
			var waiting = reg && (reg.waiting || null);
			if (!waiting && !demo) { pending = null; pintarAvisoUpdate(); return; }
			pending = waiting;
			if (!demo && waiting && !ocupado() && navigator.serviceWorker.controller) {
				aplicar(waiting);
				return;
			}
			pintarAvisoUpdate();
		}
		var visto = false;
		function mirar(reg) {
			if (!reg) { return; }
			if (reg.waiting) { ofrecer(reg); }
			if (visto) { return; }
			visto = true;
			reg.addEventListener('updatefound', function () {
				var nw = reg.installing;
				if (!nw) { return; }
				nw.addEventListener('statechange', function () {
					if (nw.state === 'installed' && navigator.serviceWorker.controller) { ofrecer(reg); }
				});
			});
		}
		function chequear() {
			if (!('serviceWorker' in navigator) || !navigator.onLine) { return; }
			navigator.serviceWorker.getRegistration().then(function (reg) {
				if (!reg) { return; }
				return reg.update().then(function () { mirar(reg); ofrecer(reg); });
			}).catch(function () {});
		}
		function sincronizar() {
			if (pending || demo) { ofrecer({ waiting: pending }); }
		}
		document.addEventListener('click', function (e) {
			var cerrar = e.target.closest && e.target.closest('[data-act="palla-update-cerrar"]');
			if (cerrar) {
				e.preventDefault();
				avisoOculto = true;
				demo = false;
				pintarAvisoUpdate();
				return;
			}
			var el = e.target.closest && e.target.closest('[data-act="palla-update"], [data-act="palla-demo-update"]');
			if (!el) { return; }
			e.preventDefault();
			if (el.getAttribute('data-act') === 'palla-demo-update') {
				demo = true;
				avisoOculto = false;
				pending = pending || { postMessage: function () {} };
				pintarAvisoUpdate();
				return;
			}
			demo = false;
			aplicar(pending && pending.postMessage ? pending : (pending || null));
		});
		if (demo) { pending = pending || { postMessage: function () {} }; pintarAvisoUpdate(); }
		if ('serviceWorker' in navigator && C.sw && location.protocol === 'https:') {
			var teniaControl = !!navigator.serviceWorker.controller;
			navigator.serviceWorker.addEventListener('controllerchange', function () {
				if (!teniaControl) { teniaControl = true; return; }
				if (reloading) { return; }
				reloading = true;
				try { sessionStorage.setItem(UPD_KEY, '1'); } catch (e) {}
				location.reload();
			});
			navigator.serviceWorker.register(C.sw, { scope: C.scope || './', updateViaCache: 'none' }).then(function (reg) {
				mirar(reg);
				ofrecer(reg);
				chequear();
			}).catch(function () {});
			document.addEventListener('visibilitychange', function () {
				if (document.visibilityState === 'visible') { chequear(); sincronizar(); }
			});
			window.addEventListener('hashchange', sincronizar);
			setInterval(function () { if (navigator.onLine) { chequear(); } }, 15 * 60 * 1000);
		}
		window.PallaUpdate = { check: chequear, sync: sincronizar, demo: function () { demo = true; pending = pending || { postMessage: function () {} }; pintarAvisoUpdate(); } };
	}
	try { state.tarifaRecientes = JSON.parse(store.get('palla.tarifas.rec') || '[]'); } catch (eRec) { state.tarifaRecientes = []; }
	try { state.tarifas = JSON.parse(store.get('palla.tarifas') || 'null') || (C.tarifas || null); } catch (eTa) { state.tarifas = C.tarifas || null; }
	var capM = /[?&]captura=([\w-]+)/.exec(location.search || '');
	if (capM && window.PallaUI) {
		app.innerHTML = window.PallaUI.captura(capM[1]);
	} else {
		render();
		Q.open().then(start);
	}
})();
