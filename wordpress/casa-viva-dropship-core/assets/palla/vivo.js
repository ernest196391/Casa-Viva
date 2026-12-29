/* Pa'llá · SEGUIMIENTO EN VIVO (seguimiento-vivo-1712, diseño aprobado del 16-dic-2026: S1–S7 y V1–V6).
 * Un solo componente para todos: el mensajero (app), el cliente (/seguimiento/), la gestora y la administración, la tienda
 * (/palla/tienda/) y, más adelante, el taxi y los negocios. Todo son TRAMOS: origen → destino, cada uno con su ETA y su
 * progreso 0–100 % (distancia recorrida sobre la ruta ÷ distancia del tramo; vuelve a 0 en cada tramo).
 *   PallaVivo.mapa(el, opts)        → Promise<ctrl>  mapa a sangre (MapLibre + nuestro PMTiles), marcadores y ruta.
 *   PallaVivo.tramo(key, perfil)    → calculadora de un tramo: .calc(veh, from, to) → Promise<{ m, s, pct, falta, hecho, aprox }>
 *   PallaVivo.rango / km / hace     → textos «5–8 min», «≈ 6 min», «2,1 km», «hace 3 min».
 *   PallaVivo.seguimiento(root, o)  → la vista web del cliente, la gestora (V1–V4, V6).
 *   PallaVivo.flota(root, o)        → la vista de la tienda (V5).
 * Rutas por calles: nuestro OSRM del VPS (ruta.js): 'cycling' para mensajeros y 'driving' para taxi y negocios. Si no
 * contesta en 8 s: línea recta y los minutos con «≈». Sin Google. Animación: interpolación lineal del marcador entre dos
 * posiciones (lo que dura el intervalo) y giro de 300 ms; con «reducir movimiento», salta. */
(function (w) {
	'use strict';
	if (w.PallaVivo) { return; }
	var SELF = (document.currentScript && document.currentScript.src) || '';
	var REDUCE = !!(w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches);
	var ASFALTO = '#1A1714', GRIS_RUTA = '#C9C2B6', HABANA = [23.125, -82.38];

	// ── utilidades
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function rad(d) { return d * Math.PI / 180; }
	function ok(p) { return !!(p && p.length === 2 && isFinite(+p[0]) && isFinite(+p[1]) && (+p[0] !== 0 || +p[1] !== 0)); }
	function dist(a, b) {
		var x = Math.pow(Math.sin(rad(b[0] - a[0]) / 2), 2) + Math.cos(rad(a[0])) * Math.cos(rad(b[0])) * Math.pow(Math.sin(rad(b[1] - a[1]) / 2), 2);
		return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(x)));
	}
	function bearing(a, b) {
		var y = Math.sin(rad(b[1] - a[1])) * Math.cos(rad(b[0]));
		var x = Math.cos(rad(a[0])) * Math.sin(rad(b[0])) - Math.sin(rad(a[0])) * Math.cos(rad(b[0])) * Math.cos(rad(b[1] - a[1]));
		return (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
	}
	function ll(p) { return [p[1], p[0]]; }
	// La posición sobre la línea más cercana: { i (tramo), t (0–1), d (m hasta la línea), along (m desde el inicio), total }
	function proyectar(coords, p) {
		var best = null, along = 0, total = 0, k = Math.cos(rad(p[0])), M = 111320;
		for (var i = 0; i < coords.length - 1; i++) {
			var a = coords[i], b = coords[i + 1];
			var ax = (a[1] - p[1]) * M * k, ay = (a[0] - p[0]) * M, bx = (b[1] - p[1]) * M * k, by = (b[0] - p[0]) * M;
			var dx = bx - ax, dy = by - ay, L = Math.sqrt(dx * dx + dy * dy);
			var t = L > 0 ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / (L * L))) : 0;
			var cx = ax + t * dx, cy = ay + t * dy, d = Math.sqrt(cx * cx + cy * cy);
			if (!best || d < best.d) { best = { i: i, t: t, d: d, along: along + t * L, pt: [a[0] + t * (b[0] - a[0]), a[1] + t * (b[1] - a[1])] }; }
			along += L;
		}
		total = along;
		if (!best) { return { i: 0, t: 0, d: coords.length ? dist(coords[0], p) : 0, along: 0, total: 0, pt: coords[0] || p }; }
		best.total = total;
		return best;
	}
	function partir(coords, pr) { // → [hecho, falta] cortando en la proyección
		var hecho = coords.slice(0, pr.i + 1).concat([pr.pt]);
		var falta = [pr.pt].concat(coords.slice(pr.i + 1));
		return [hecho, falta];
	}

	// ── textos
	function rango(s, aprox, perfil) {
		var min = Math.max(0, (+s || 0) / 60);
		if (aprox) { return '≈ ' + Math.max(1, Math.round(min)) + ' min'; }
		var lo, hi;
		if (perfil === 'cycling') { lo = Math.max(1, Math.round(min * 0.6)); hi = Math.max(lo + 1, Math.round(min)); } // moto ↔ bici
		else { lo = Math.max(1, Math.round(min)); hi = Math.max(lo + 1, Math.round(min * 1.5)); } // con tráfico
		return lo + '–' + hi + ' min';
	}
	function minutos(s, aprox) { var m = Math.max(1, Math.round((+s || 0) / 60)); return (aprox ? '≈ ' : '') + m + ' min'; }
	function km(m) {
		m = +m || 0;
		if (m < 950) { return Math.max(10, Math.round(m / 10) * 10) + ' m'; }
		return (Math.round(m / 100) / 10).toFixed(1).replace('.', ',') + ' km';
	}
	function hace(seg) { var m = Math.max(1, Math.round(seg / 60)); return m < 60 ? m + ' min' : Math.floor(m / 60) + ' h'; }

	// ── rutas: ruta.js (OSRM del VPS)
	var rutaP = null;
	function rutaJs() {
		if (w.PallaRuta) { return Promise.resolve(w.PallaRuta); }
		if (rutaP) { return rutaP; }
		var src = (w.PALLA && w.PALLA.rutaUrl) || SELF.replace(/vivo\.js(\?[^#]*)?$/, 'ruta.js$1');
		rutaP = new Promise(function (res) {
			var s = document.createElement('script'); s.src = src;
			s.onload = function () { res(w.PallaRuta || null); }; s.onerror = function () { rutaP = null; res(null); };
			document.head.appendChild(s);
		});
		return rutaP;
	}
	function pedirRuta(a, b, perfil) {
		return rutaJs().then(function (R) { return R ? R.get(a, b, perfil) : null; }).catch(function () { return null; });
	}
	var VEL = { cycling: 300, driving: 400 }; // m/min en línea recta × 1,35 (sin OSRM): como el servidor

	/** Calculadora de un tramo. key = único por viaje y tramo (p. ej. «4521:tienda»): guarda el % para que no retroceda. */
	function tramo(key, perfil) {
		perfil = perfil === 'driving' ? 'driving' : 'cycling';
		var st = { base: null, baseKey: '', cur: null, pidiendo: false, ultimoPedido: 0, max: 0 };
		try { st.max = +(w.sessionStorage.getItem('pv.pct.' + key) || 0) || 0; } catch (e) {}
		function guardar(p) { if (p > st.max) { st.max = p; try { w.sessionStorage.setItem('pv.pct.' + key, String(p)); } catch (e) {} } return st.max; }
		function recta(a, b) { var m = dist(a, b) * 1.35; return { coords: [a, b], m: m, s: m / VEL[perfil] * 60, aprox: true }; }
		/** veh = [lat, lon] o null; from = inicio del tramo (tienda en el 2.º; en el 1.º, dónde aceptó); to = destino. */
		function calc(veh, from, to) {
			if (!ok(to)) { return Promise.resolve(null); }
			var origen = ok(from) ? from : (ok(veh) ? veh : null);
			if (!origen) { return Promise.resolve(null); }
			var bk = origen[0].toFixed(4) + ',' + origen[1].toFixed(4) + ';' + to[0].toFixed(4) + ',' + to[1].toFixed(4);
			var pBase = st.base && st.baseKey === bk ? Promise.resolve(st.base) : pedirRuta(origen, to, perfil).then(function (r) {
				var b = r && r.coords && r.coords.length > 1 ? { coords: r.coords, m: r.m || r.km * 1000, s: r.s || r.min * 60, aprox: false } : recta(origen, to);
				if (!b.aprox || !st.base || st.baseKey !== bk) { st.base = b; st.baseKey = bk; }
				return b;
			});
			return pBase.then(function (base) {
				var p = ok(veh) ? veh : origen;
				var cur = st.cur && st.cur.to === to.join(',') ? st.cur : null;
				if (!cur && !base.aprox) { cur = st.cur = { coords: base.coords, m: base.m, s: base.s, to: to.join(','), aprox: false }; }
				var pr = cur ? proyectar(cur.coords, p) : null;
				var lejos = !pr || pr.d > 60;
				var pCur;
				if (lejos && Date.now() - st.ultimoPedido > 12000) { // se salió de la ruta (o no había): ruta nueva desde donde está
					st.ultimoPedido = Date.now();
					pCur = pedirRuta(p, to, perfil).then(function (r) {
						if (r && r.coords && r.coords.length > 1) { st.cur = { coords: r.coords, m: r.m || r.km * 1000, s: r.s || r.min * 60, to: to.join(','), aprox: false }; return st.cur; }
						return null;
					});
				} else { pCur = Promise.resolve(lejos ? null : cur); }
				return pCur.then(function (c) {
					var res;
					if (c) {
						var q = proyectar(c.coords, p), parte = partir(c.coords, q);
						var resto = q.total > 0 ? (q.total - q.along) / q.total : 1;
						var m = c.m * resto, s = c.s * resto;
						res = { m: m, s: s, falta: parte[1], hecho: parte[0], aprox: false };
					} else {
						var rr = recta(p, to);
						res = { m: rr.m, s: rr.s, falta: [p, to], hecho: [], aprox: true };
					}
					var D = Math.max(base.m, res.m, 1);
					var pct = Math.round(100 * (1 - res.m / D));
					if (dist(p, to) < 40) { pct = 100; }
					res.pct = guardar(Math.max(0, Math.min(100, pct)));
					res.total = D;
					return res;
				});
			});
		}
		return { calc: calc, pct: function () { return st.max; }, perfil: perfil };
	}

	// iconos-1712 (Ernesto 16-dic 23:12): un icono por vehículo (moto, bici, triciclo, taxi básico, taxi confort), frente arriba, gira con el rumbo.
	var VEH_BASE = (function () {
		var ss = document.querySelectorAll('script[src*="/palla/vivo.js"]'), s = ss.length ? ss[ss.length - 1] : null;
		return s ? s.src.replace(/vivo\.js.*$/, 'vehiculos/') : SELF.replace(/vivo\.js.*$/, 'vehiculos/');
	})();
	function vehKey(v) {
		v = String(v || '');
		if (/^(moto|bici|triciclo|taxi-basico|taxi-confort)$/.test(v)) { return v; }
		if (/bici/i.test(v)) { return 'bici'; }
		if (/triciclo/i.test(v)) { return 'triciclo'; }
		if (/confort/i.test(v)) { return 'taxi-confort'; }
		if (/taxi|auto|carro/i.test(v)) { return 'taxi-basico'; }
		return 'moto';
	}
	function vehImg(v, px) { return '<img class="pv-veh" src="' + VEH_BASE + vehKey(v) + '.svg" alt="" width="' + px + '" height="' + px + '" draggable="false">'; }
	// ── el mapa
	var SVG = {
		// Moto vista desde arriba: amarilla con contorno asfalto sobre un halo blanco. Mira hacia arriba (0°) y gira con el rumbo.
		moto: '<svg viewBox="0 0 44 44" aria-hidden="true"><circle cx="22" cy="22" r="20.5" fill="#fff" stroke="rgba(26,23,20,.22)" stroke-width="1"/>'
			+ '<g class="pv-moto__giro"><rect x="19.6" y="8.2" width="4.8" height="6.4" rx="2.4" fill="#1A1714"/>'
			+ '<rect x="13.6" y="13.6" width="16.8" height="2.4" rx="1.2" fill="#1A1714"/>'
			+ '<path d="M18.4 16.4h7.2a2 2 0 0 1 2 2v7.2c0 2.6-1.9 4.6-4.2 4.9h-2.8c-2.3-.3-4.2-2.3-4.2-4.9v-7.2a2 2 0 0 1 2-2z" fill="#FFC21A" stroke="#1A1714" stroke-width="1.6"/>'
			+ '<rect x="20.2" y="18.6" width="3.6" height="5.8" rx="1.8" fill="#1A1714"/>'
			+ '<rect x="19.6" y="30.2" width="4.8" height="6" rx="2.4" fill="#1A1714"/></g></svg>',
		tienda: '<svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#1A1714" stroke="#fff" stroke-width="2"/>'
			+ '<path d="M9.5 10.5h13l1.2 3.4a2 2 0 0 1-3.8 1 2 2 0 0 1-4 0 2 2 0 0 1-4 0 2 2 0 0 1-3.8-1z" fill="none" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/>'
			+ '<path d="M10.8 16.6v5.4h10.4v-5.4M14.6 22v-3.2h2.8V22" fill="none" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/></svg>',
		cliente: '<svg viewBox="0 0 28 36" aria-hidden="true"><path d="M14 35S2 22.4 2 13.6a12 12 0 1 1 24 0C26 22.4 14 35 14 35z" fill="#1A1714" stroke="#fff" stroke-width="1.6"/><circle cx="14" cy="13.6" r="4.2" fill="#fff"/></svg>',
		punto: '<svg viewBox="0 0 14 14" aria-hidden="true"><circle cx="7" cy="7" r="5" fill="#8F877C" stroke="#fff" stroke-width="2"/></svg>'
	};
	function cargarMapa() {
		if (w.PallaMapa && w.PallaMapa._base) { return Promise.resolve(w.PallaMapa._base); }
		var src = (w.PALLA && w.PALLA.mapaUrl) || SELF.replace(/vivo\.js(\?[^#]*)?$/, 'mapa.js$1');
		return new Promise(function (res, rej) {
			var s = document.createElement('script'); s.src = src;
			s.onload = function () { if (w.PallaMapa && w.PallaMapa._base) { res(w.PallaMapa._base); } else { rej(new Error('mapa')); } };
			s.onerror = function () { rej(new Error('mapa')); };
			document.head.appendChild(s);
		});
	}
	function vacio() { return { type: 'FeatureCollection', features: [] }; }
	function lineas(list) { return { type: 'FeatureCollection', features: (list || []).filter(function (c) { return c && c.length > 1; }).map(function (c) { return { type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: c.map(ll) } }; }) }; }

	/**
	 * opts: { pad: () => {top, bottom, left, right}, mov: ms de la animación del vehículo (por defecto 4000), centrar: elemento botón }
	 * ctrl.pintar({ veh: [lat, lon], rumbo, tienda, cliente, origen, falta, hecho, futuro, perdido, flota: [{ key, pos, rumbo }], enfocar: [puntos], nuevoEncuadre: bool })
	 */
	function mapa(el, opts) {
		opts = opts || {};
		return cargarMapa().then(function (B) { return B.load().then(function (gl) { return [B, gl]; }); }).then(function (x) {
			var B = x[0], gl = x[1];
			var map;
			try {
				map = new gl.Map({
					container: el, style: B.style(), center: ll(HABANA), zoom: 13, minZoom: 9, maxZoom: 18,
					maxBounds: [[-86.5, 18.8], [-72.5, 24.4]], attributionControl: false, dragRotate: false, pitchWithRotate: false,
					touchPitch: false, pixelRatio: Math.min(w.devicePixelRatio || 1, 2), fadeDuration: 0
				});
			} catch (e) {
				el.innerHTML = '<div class="pv-sin-mapa">Este móvil no puede enseñar el mapa.</div>';
				throw e;
			}
			map.touchZoomRotate.disableRotation();
			map.keyboard.disableRotation();
			var S = { styled: false, data: null, mk: {}, sigue: true, encuadrado: false, anim: {}, deg: {}, last: {} };
			map.on('dragstart', function () { S.sigue = false; });
			map.on('error', function (e) { if (w.console) { console.warn('pv-mapa:', e && e.error ? e.error.message || e.error : e); } });
			map.on('load', function () {
				var antes = map.getLayer('nombre-agua') ? 'nombre-agua' : undefined;
				['pv-hecho', 'pv-futuro', 'pv-perdido', 'pv-falta', 'pv-flota'].forEach(function (id) { map.addSource(id, { type: 'geojson', data: vacio() }); });
				var lay = { 'line-cap': 'round', 'line-join': 'round' };
				map.addLayer({ id: 'pv-hecho', type: 'line', source: 'pv-hecho', layout: lay, paint: { 'line-color': GRIS_RUTA, 'line-width': 4 } }, antes);
				map.addLayer({ id: 'pv-futuro', type: 'line', source: 'pv-futuro', layout: { 'line-join': 'round' }, paint: { 'line-color': ASFALTO, 'line-width': 2.5, 'line-dasharray': [1.6, 1.4] } }, antes);
				map.addLayer({ id: 'pv-flota', type: 'line', source: 'pv-flota', layout: lay, paint: { 'line-color': ASFALTO, 'line-width': 3 } }, antes);
				map.addLayer({ id: 'pv-falta', type: 'line', source: 'pv-falta', layout: lay, paint: { 'line-color': ASFALTO, 'line-width': 4 } }, antes);
				map.addLayer({ id: 'pv-perdido', type: 'line', source: 'pv-perdido', layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': '#9C958A', 'line-width': 3, 'line-dasharray': [0.2, 1.8] } }, antes);
				S.styled = true;
				if (S.data) { lineasPintar(S.data); }
			});
			function lineasPintar(d) {
				if (!S.styled) { return; }
				map.getSource('pv-hecho').setData(lineas(d.hecho ? [d.hecho] : []));
				map.getSource('pv-falta').setData(lineas(d.falta ? [d.falta] : []));
				map.getSource('pv-futuro').setData(lineas(d.futuro ? [d.futuro] : []));
				map.getSource('pv-perdido').setData(lineas(d.perdido ? [d.perdido] : []));
				map.getSource('pv-flota').setData(lineas(d.flotaRutas || []));
			}
			function marcador(key, kind, at, extra) {
				var m = S.mk[key];
				var vk = kind === 'moto' ? vehKey(extra && extra.veh) : '';
				if (!m || m._pvKind !== kind + '|' + vk) {
					if (m) { m.remove(); }
					var e = document.createElement('div');
					e.className = 'pv-mk pv-mk--' + kind;
					e.innerHTML = kind === 'moto' ? vehImg(vk, 48) : (SVG[kind] || SVG.punto); // iconos-1712
					if (extra && extra.label) { e.setAttribute('aria-label', extra.label); e.setAttribute('role', 'img'); }
					m = new gl.Marker({ element: e, anchor: kind === 'cliente' ? 'bottom' : 'center' });
					m._pvKind = kind + '|' + vk; m.setLngLat(ll(at)).addTo(map); S.mk[key] = m;
				}
				m._pvVisto = true;
				return m;
			}
			function mover(key, m, to, dur) { // interpolación lineal (lo que dura el intervalo entre puntos)
				var from = m.getLngLat(), a = S.anim[key];
				if (a) { cancelAnimationFrame(a); S.anim[key] = 0; }
				var d = dist([from.lat, from.lng], to);
				if (REDUCE || !dur || d < 1 || d > 3000) { m.setLngLat(ll(to)); return; }
				var t0 = performance.now();
				var paso = function (t) {
					var k = Math.min(1, (t - t0) / dur);
					m.setLngLat([from.lng + (to[1] - from.lng) * k, from.lat + (to[0] - from.lat) * k]);
					if (k < 1) { S.anim[key] = requestAnimationFrame(paso); } else { S.anim[key] = 0; }
				};
				S.anim[key] = requestAnimationFrame(paso);
			}
			function girar(key, m, at, rumbo) {
				var deg = rumbo;
				if (deg == null) {
					var last = S.last[key];
					if (last && dist(last, at) > 6) { deg = bearing(last, at); }
					if (!last || dist(last, at) > 6) { S.last[key] = at; }
				}
				if (deg == null) { deg = S.deg[key]; }
				if (deg == null) { return; }
				// el camino más corto (de 350° a 10° no da la vuelta entera)
				var prev = S.deg[key] == null ? deg : S.deg[key], diff = ((deg - prev) % 360 + 540) % 360 - 180;
				S.deg[key] = prev + diff;
				var g = m.getElement().querySelector('img,svg'); // iconos-1712: gira el icono del vehículo
				if (g) { g.style.transform = 'rotate(' + Math.round(S.deg[key]) + 'deg)'; }
			}
			function pad() {
				var p = opts.pad ? opts.pad() : { top: 72, bottom: 220, left: 40, right: 40 };
				var h = el.clientHeight, wd = el.clientWidth;
				if (h && p.top + p.bottom > h - 60) { var f = (h - 60) / (p.top + p.bottom); p.top *= f; p.bottom *= f; }
				if (wd && p.left + p.right > wd - 60) { p.left = p.right = 20; }
				return p;
			}
			function encuadrar(pts, animar) {
				pts = pts.filter(ok);
				if (!pts.length || !el.clientHeight) { return false; }
				map.resize();
				var dur = animar && !REDUCE ? 600 : 0;
				if (pts.length === 1) { map.easeTo({ center: ll(pts[0]), zoom: 16, padding: pad(), duration: dur }); return true; }
				var b = new gl.LngLatBounds(ll(pts[0]), ll(pts[0]));
				pts.forEach(function (p) { b.extend(ll(p)); });
				map.fitBounds(b, { padding: pad(), maxZoom: 16.5, duration: dur });
				return true;
			}
			function fuera(p) { // ¿se sale de lo que se ve (con el panel)?
				if (!ok(p)) { return false; }
				var px = map.project(ll(p)), q = pad();
				return px.x < q.left * 0.5 || px.y < q.top * 0.6 || px.x > el.clientWidth - q.right * 0.5 || px.y > el.clientHeight - q.bottom * 0.9;
			}
			var ctrl = {
				map: map,
				pintar: function (d) {
					S.data = d;
					Object.keys(S.mk).forEach(function (k) { S.mk[k]._pvVisto = false; });
					if (ok(d.tienda)) { marcador('tienda', 'tienda', d.tienda, { label: 'Tienda' }).setLngLat(ll(d.tienda)); }
					if (ok(d.cliente)) { marcador('cliente', 'cliente', d.cliente, { label: 'Cliente' }).setLngLat(ll(d.cliente)); }
					if (ok(d.origen)) { marcador('origen', 'punto', d.origen).setLngLat(ll(d.origen)); }
					if (ok(d.veh)) { var m = marcador('veh', 'moto', d.veh, { label: 'Mensajero', veh: d.vehiculo }); mover('veh', m, d.veh, d.nuevoEncuadre ? 0 : (opts.mov == null ? 4000 : opts.mov)); girar('veh', m, d.veh, d.rumbo); }
					(d.flota || []).forEach(function (f) { if (!ok(f.pos)) { return; } var mf = marcador('f' + f.key, 'moto', f.pos, { label: f.label || '', veh: f.vehiculo }); mover('f' + f.key, mf, f.pos, opts.mov == null ? 4000 : opts.mov); girar('f' + f.key, mf, f.pos, f.rumbo); });
					Object.keys(S.mk).forEach(function (k) { if (!S.mk[k]._pvVisto) { S.mk[k].remove(); delete S.mk[k]; } });
					lineasPintar(d);
					var foco = (d.enfocar || []).filter(ok);
					if (d.nuevoEncuadre) { S.encuadrado = false; S.sigue = true; }
					if (!S.encuadrado) { S.encuadrado = encuadrar(foco, true); }
					else if (S.sigue && foco.some(fuera)) { encuadrar(foco, true); }
				},
				centrar: function () { S.sigue = true; encuadrar(((S.data && S.data.enfocar) || []).filter(ok), true); },
				resize: function () { map.resize(); }
			};
			return ctrl;
		});
	}

	// ── piezas de interfaz comunes
	var MARCA = '<svg viewBox="0 0 1000 1000" aria-hidden="true"><rect width="1000" height="1000" rx="220" fill="#FFC21A"/><path fill="#1A1714" fill-rule="evenodd" d="M600 240A160 160 0 0 1 760 400A160 160 0 0 1 600 560L390 560L390 732A28 28 0 0 1 362 760L268 760A28 28 0 0 1 240 732L240 268A28 28 0 0 1 268 240Z M615.67 386.42A14 14 0 0 1 615.67 413.58L407.4 465.65A14 14 0 0 1 390 452.07L390 347.93A14 14 0 0 1 407.4 334.35Z"/></svg>';
	var ICO = {
		centrar: '<circle cx="12" cy="12" r="6.5"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3"/>',
		telefono: '<path d="M8 3h3l1 4-2 1a12 12 0 0 0 6 6l1-2 4 1v3a2 2 0 0 1-2 2A16 16 0 0 1 6 5a2 2 0 0 1 2-2z"/>',
		persona: '<circle cx="12" cy="8" r="3"/><path d="M6 19c.8-3 3-4.5 6-4.5s5.2 1.5 6 4.5"/>',
		pin: '<path d="M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10z"/><circle cx="12" cy="11" r="1.6"/>',
		chat: '<path d="M5 6h14a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H9l-4 3V7a1 1 0 0 1 1-1z"/>',
		reloj: '<circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/>',
		check: '<path d="M5 12.5l4.2 4.2L19 7"/>',
		flecha: '<path d="M5 12h14M13 6l6 6-6 6"/>',
		circulo: '<circle cx="12" cy="12" r="5"/>'
	};
	function ico(n, cls) { return '<svg class="pv-ico' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICO[n] || '') + '</svg>'; }
	function barra(pct) {
		pct = Math.max(0, Math.min(100, Math.round(+pct || 0)));
		return '<div class="pv-barra"><span class="pv-barra__pct">' + pct + ' %</span><div class="pv-barra__riel" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '"><i style="transform:scaleX(' + (pct / 100) + ')"></i></div></div>';
	}
	function cabecera(pill, href) {
		return '<header class="pv-top">' + (pill ? (href ? '<a class="pv-pill" href="' + esc(href) + '">' + esc(pill) + '</a>' : '<span class="pv-pill">' + esc(pill) + '</span>') : '<span></span>') + '</header>'; // kit1612sinp: sin logo «P»
	}
	function atribucion() { return '<details class="pv-osm pv-osm--i"><summary aria-label="© OpenStreetMap">ⓘ</summary><a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap</a></details>'; } // mapa-1712b: solo la ⓘ; el crédito sale al tocarla
	function nombreCorto(n) { // «Dayana Rodríguez» → «Dayana R.»
		var p = String(n || '').trim().split(/\s+/);
		if (!p[0]) { return ''; }
		return p[0] + (p[1] && /^\p{L}/u.test(p[1]) ? ' ' + p[1].charAt(0).toUpperCase() + '.' : '');
	}

	// ────────────────────────────────────────────────────────── Seguimiento web (cliente V1–V3 y V6; gestora V4)
	/**
	 * root: elemento donde se monta (pantalla completa). o: {
	 *   numero, datos() → Promise<payload> (cada 5 s), tienda: WhatsApp de la tienda (dígitos), marcarCasa: function | null }
	 * payload.ruta (servidor): { active, delivered, stage, name, pos {lat, lon, ago}, trail, store, dest, origin, arrived,
	 *   enTienda, pct, eta, perfil, needsPoint, timeline [{k, label, at}], equipo }
	 */
	function seguimiento(root, o) {
		var S = { ctrl: null, data: null, tramos: {}, timer: 0, ultimo: '', pinta: 0, stageAnunciado: '' };
		root.classList.add('pv', 'pv-seg');
		root.innerHTML = '<div class="pv-mapa" data-pv-mapa></div>' + cabecera('Pedido #' + o.numero)
			+ '<button type="button" class="pv-redondo pv-centrar" data-pv-centrar aria-label="Centrar el mapa">' + ico('centrar') + '</button>'
			+ atribucion() + '<section class="pv-panel" data-pv-panel aria-live="off"><span class="pv-asa" aria-hidden="true"></span><div data-pv-cuerpo></div></section>'
			+ '<p class="pv-sr" aria-live="polite" data-pv-anuncio></p>';
		var mapaEl = root.querySelector('[data-pv-mapa]'), panel = root.querySelector('[data-pv-panel]'), cuerpo = root.querySelector('[data-pv-cuerpo]');
		var listo = mapa(mapaEl, { pad: function () { return { top: 76, bottom: (panel.offsetHeight || 190) + 28, left: 44, right: 44 }; }, mov: 4500 })
			.then(function (c) { S.ctrl = c; if (S.data) { pintar(S.data); } return c; })
			.catch(function () { mapaEl.innerHTML = '<div class="pv-sin-mapa">El mapa no cargó ahora. Se ve el estado abajo.</div>'; });
		root.querySelector('[data-pv-centrar]').addEventListener('click', function () { if (S.ctrl) { S.ctrl.centrar(); } });
		root.addEventListener('click', function (e) {
			var a = e.target.closest('[data-pv-casa]');
			if (a && o.marcarCasa) { e.preventDefault(); o.marcarCasa(); }
		});
		function wa(texto) { return o.tienda ? 'https://wa.me/' + String(o.tienda).replace(/\D/g, '') + '?text=' + encodeURIComponent(texto) : '#'; }
		function pintar(p) {
			var r = (p && p.ruta) || {};
			var entregado = !!(r.delivered || /^(delivered|cash_returned|closed)$/.test(String(p.status || '')));
			var etapa = entregado ? 'fin' : (r.stage === 'cliente' ? 'cliente' : 'tienda');
			var pos = r.pos && ok([r.pos.lat, r.pos.lon]) ? [+r.pos.lat, +r.pos.lon] : null;
			var ago = r.pos ? (+r.pos.ago || 0) : 0;
			var tienda = ok(r.store) ? r.store : null, cliente = ok(r.dest) ? r.dest : null;
			var perfil = r.perfil === 'driving' ? 'driving' : 'cycling';
			var from = etapa === 'cliente' ? tienda : (ok(r.origin) ? r.origin : null);
			var to = etapa === 'cliente' ? cliente : tienda;
			var key = o.numero + ':' + etapa;
			if (etapa !== 'fin' && !S.tramos[key]) { S.tramos[key] = tramo(key, perfil); }
			var calcP = etapa !== 'fin' && to ? S.tramos[key].calc(pos, from, to) : Promise.resolve(null);
			var sello = ++S.pinta;
			calcP.then(function (c) {
				if (sello !== S.pinta) { return; }
				var pct = etapa === 'fin' ? 100 : Math.max(c ? c.pct : 0, +r.pct || 0);
				var eta = c ? rango(c.s, c.aprox, perfil) : (r.eta ? '≈ ' + r.eta + ' min' : '');
				var viejo = !entregado && pos && ago > 120;
				var equipo = !!r.equipo;
				var html = '';
				if (etapa === 'fin') {
					html = '<h1 class="pv-titulo pv-titulo--check">' + '<span class="pv-check">' + ico('check') + '</span>Entregado</h1>'
						+ '<p class="pv-sub">Tu pedido llegó. ¡Gracias por confiar en nosotros!</p>' + barra(100)
						+ (equipo ? linea(r) : '<a class="pv-btn" href="' + esc(wa('Hola, les cuento qué tal me fue con mi pedido #' + o.numero + ': ')) + '" target="_blank" rel="noopener">Cuéntanos qué tal te fue</a>');
				} else if (equipo) { // V4: gestora y administración
					html = '<p class="pv-fila1">#' + esc(o.numero) + (r.name ? ' · ' + esc(nombreCorto(r.name)) : '') + '</p>'
						+ '<p class="pv-sub">' + esc((etapa === 'cliente' ? 'Hacia el cliente' : (r.enTienda ? 'En la tienda' : 'Hacia la tienda')) + (eta && !(etapa === 'tienda' && r.enTienda) ? ' · ' + eta : '')) + '</p>'
						+ barra(etapa === 'tienda' && r.enTienda ? 100 : pct) + linea(r)
						+ (viejo ? '<p class="pv-viejo">' + ico('reloj') + '<span>Ubicación de hace ' + hace(ago) + ' · se actualiza al volver la señal</span></p>' : '');
				} else { // V1, V2, V6
					// 16-dic 18:57 (Ernesto): el cliente llama DIRECTO a su mensajero (sin número oculto ni pasar por la tienda).
					// En pantalla solo el nombre corto y el botón redondo; sin mensajero asignado queda «Escribir a la tienda».
					var men = p && p.mensajero && p.mensajero.tel ? p.mensajero : null;
					var quien = nombreCorto((men && men.nombre) || r.name || '');
					var titulo = etapa === 'cliente' ? (r.arrived ? 'Tu mensajero llegó' : 'Tu pedido va en camino') : 'Tu mensajero va a buscar tu pedido';
					html = '<p class="pv-etiqueta">' + esc(titulo) + '</p>'
						+ '<p class="pv-min">' + esc(r.arrived && etapa === 'cliente' ? 'Ya está en tu puerta' : (eta || '—')) + '</p>'
						+ barra(r.arrived && etapa === 'cliente' ? 100 : pct)
						+ (viejo ? '<p class="pv-viejo">' + ico('reloj') + '<span>Ubicación de hace ' + hace(ago) + ' · se actualiza al volver la señal</span></p>'
							: (function () {
								var v = p && p.vehiculo && (p.vehiculo.marca || p.vehiculo.foto) ? p.vehiculo : null;
								var vCard = v ? '<div class="pv-vehcard">'
									+ (v.foto ? '<img class="pv-vehcard__foto" src="' + esc(v.foto) + '" alt="' + esc(v.marca || 'Vehículo') + '" onerror="this.style.display=\'none\'">' : '')
									+ '<div class="pv-vehcard__info"><b>' + esc(v.marca || v.tipoTexto || 'Vehículo') + '</b>'
									+ (v.color ? '<span>' + esc(v.color) + '</span>' : '') + '</div>'
									+ (v.chapa ? '<span class="pv-vehcard__chapa">' + esc(v.chapa) + '</span>' : '')
									+ '</div>' : '';
								return vCard + '<div class="pv-persona"><span class="pv-avatar pv-avatar--veh">' + vehImg(r.vehiculo, 32) + '</span><span class="pv-persona__nombre">' + esc(quien) + '</span>';
							})()
							+ (etapa === 'cliente' && r.needsPoint && o.marcarCasa ? '<a class="pv-enlace" href="#" data-pv-casa>' + ico('pin') + 'Marcar mi casa</a>' : '')
							+ (men ? '<a class="pv-tel" href="tel:+' + esc(String(men.tel).replace(/\D/g, '')) + '" aria-label="' + esc('Llamar a ' + (quien || 'tu mensajero')) + '" data-pv-llamar>' + ico('telefono') + '</a>'
								: (etapa === 'cliente' && r.needsPoint && o.marcarCasa ? '' : '<a class="pv-enlace" href="' + esc(wa('Hola, sobre mi pedido #' + o.numero + ': ')) + '" target="_blank" rel="noopener">' + ico('chat') + 'Escribir a la tienda</a>')) + '</div>');
				}
				if (html !== S.ultimo) { cuerpo.innerHTML = html; S.ultimo = html; root.style.setProperty('--pv-panel', panel.offsetHeight + 'px'); }
				var anuncio = etapa + (r.enTienda ? '1' : '') + (r.arrived ? '2' : '');
				if (anuncio !== S.stageAnunciado) { // aria-live solo al cambiar de tramo (no en cada punto)
					var t = root.querySelector('[data-pv-anuncio]'); if (t && S.stageAnunciado) { t.textContent = (cuerpo.textContent || '').slice(0, 120); }
					S.stageAnunciado = anuncio;
				}
				if (!S.ctrl) { return; }
				var trail = (r.trail || []).filter(ok);
				var hecho = c && c.hecho && c.hecho.length > 1 ? c.hecho : null;
				var d = { tienda: tienda, cliente: cliente, veh: etapa === 'fin' ? (cliente || pos) : pos, vehiculo: r.vehiculo, enfocar: [], nuevoEncuadre: S.etapaMapa !== etapa }; // vehiculo: iconos-1712
				S.etapaMapa = etapa;
				if (etapa === 'fin') { d.hecho = trail.length > 1 ? trail : (tienda && cliente ? [tienda, cliente] : null); d.enfocar = [tienda, cliente]; }
				else if (etapa === 'tienda') {
					d.falta = c ? c.falta : null; d.hecho = hecho;
					d.futuro = tienda && cliente ? [tienda, cliente] : null; // el tramo que aún no empezó, en discontinuo (V1)
					d.enfocar = [pos, tienda, cliente];
				} else {
					d.falta = c ? c.falta : null;
					d.hecho = trail.length > 1 ? trail : hecho;
					d.enfocar = [pos, cliente];
				}
				if (viejo) { d.perdido = d.falta; d.falta = null; }
				S.ctrl.pintar(d);
				root.classList.toggle('pv-viejo-on', !!viejo);
			});
		}
		function linea(r) { // V4: aceptó · en tienda · recogió · entregó, con la hora real del servidor
			var tl = r.timeline || [];
			if (!tl.length) { return ''; }
			return '<ol class="pv-linea">' + tl.map(function (x) { return '<li class="' + (x.at ? 'is-hecho' : '') + '"><i></i><b>' + esc(x.label) + '</b><span>' + esc(x.at || '—') + '</span></li>'; }).join('') + '</ol>';
		}
		function ciclo() {
			o.datos().then(function (p) { if (p) { S.data = p; pintar(p); } }).catch(function () {});
		}
		S.poner = function (p) { S.data = p; pintar(p); };
		ciclo();
		S.timer = setInterval(function () { if (!document.hidden) { ciclo(); } }, o.cada || 5000);
		document.addEventListener('visibilitychange', function () { if (!document.hidden) { ciclo(); } });
		w.addEventListener('resize', function () { if (S.ctrl) { S.ctrl.resize(); } });
		return { poner: S.poner, listo: listo, parar: function () { clearInterval(S.timer); } };
	}

	// ────────────────────────────────────────────────────────── Tienda (V5): todos los mensajeros en reparto
	/** o: { datos() → Promise<{ rows: [{ number, name, stage: tienda|cliente, enTienda, pos{lat,lon,ago}, store, dest, eta }] }>, cada } */
	function flota(root, o) {
		var S = { ctrl: null, data: null, timer: 0, n: -1 };
		root.classList.add('pv', 'pv-flota');
		root.innerHTML = '<div class="pv-mapa" data-pv-mapa></div>' + cabecera('')
			+ '<button type="button" class="pv-redondo pv-centrar" data-pv-centrar aria-label="Centrar el mapa">' + ico('centrar') + '</button>'
			+ atribucion() + '<section class="pv-panel" data-pv-panel><span class="pv-asa" aria-hidden="true"></span><div data-pv-cuerpo></div></section>';
		var mapaEl = root.querySelector('[data-pv-mapa]'), panel = root.querySelector('[data-pv-panel]'), cuerpo = root.querySelector('[data-pv-cuerpo]');
		mapa(mapaEl, { pad: function () { return { top: 76, bottom: (panel.offsetHeight || 190) + 28, left: 44, right: 44 }; }, mov: 4500 })
			.then(function (c) { S.ctrl = c; if (S.data) { pintar(S.data); } })
			.catch(function () { mapaEl.innerHTML = '<div class="pv-sin-mapa">El mapa no cargó ahora.</div>'; });
		root.querySelector('[data-pv-centrar]').addEventListener('click', function () { if (S.ctrl) { S.ctrl.centrar(); } });
		function estado(r) {
			if (r.stage === 'cliente') { return 'Hacia el cliente' + (r.eta ? ' · ' + r.eta + ' min' : ''); }
			if (r.enTienda) { return 'En la tienda'; }
			return 'Hacia la tienda' + (r.eta ? ' · ' + r.eta + ' min' : '');
		}
		function pintar(d) {
			var rows = (d && d.rows) || [];
			cuerpo.innerHTML = '<p class="pv-etiqueta">En reparto · ' + rows.length + '</p>'
				+ (rows.length ? '<ul class="pv-lista">' + rows.map(function (r) { return '<li><span class="pv-veh-lista">' + vehImg(r.vehiculo, 32) + '</span><b>#' + esc(r.number) + ' · ' + esc(nombreCorto(r.name)) + '</b><span>' + esc(estado(r)) + '</span></li>'; }).join('') + '</ul>'
					: '<p class="pv-sub">Ahora no hay nadie en reparto.</p>');
			root.style.setProperty('--pv-panel', panel.offsetHeight + 'px');
			if (!S.ctrl) { return; }
			var tienda = null, flotaPts = [], rutas = [];
			rows.forEach(function (r) {
				if (ok(r.store)) { tienda = r.store; }
				var p = r.pos && ok([r.pos.lat, r.pos.lon]) ? [+r.pos.lat, +r.pos.lon] : null;
				if (!p) { return; }
				flotaPts.push({ key: r.number, pos: p, label: '#' + r.number, vehiculo: r.vehiculo });
				var to = r.stage === 'cliente' ? r.dest : r.store;
				if (ok(to) && !(r.stage !== 'cliente' && r.enTienda)) { rutas.push([p, to]); }
			});
			if (!tienda && d && ok(d.store)) { tienda = d.store; }
			var nuevo = S.n !== flotaPts.length; S.n = flotaPts.length;
			S.ctrl.pintar({ tienda: tienda, flota: flotaPts, flotaRutas: rutas.map(function (x) { return x; }), enfocar: [tienda].concat(flotaPts.map(function (f) { return f.pos; })), nuevoEncuadre: nuevo });
			// rutas por calles (OSRM), sin bloquear: se pintan cuando llegan
			Promise.all(rows.map(function (r) {
				var p = r.pos && ok([r.pos.lat, r.pos.lon]) ? [+r.pos.lat, +r.pos.lon] : null, to = r.stage === 'cliente' ? r.dest : r.store;
				if (!p || !ok(to) || (r.stage !== 'cliente' && r.enTienda)) { return null; }
				return pedirRuta(p, to, 'cycling').then(function (x) { return x && x.coords ? x.coords : [p, to]; });
			})).then(function (list) {
				var rr = list.filter(Boolean);
				if (S.ctrl && rr.length) { S.ctrl.pintar({ tienda: tienda, flota: flotaPts, flotaRutas: rr, enfocar: [tienda].concat(flotaPts.map(function (f) { return f.pos; })) }); }
			});
		}
		function ciclo() { o.datos().then(function (d) { if (d) { S.data = d; pintar(d); } }).catch(function () {}); }
		if (o.inicial) { S.data = o.inicial; pintar(o.inicial); }
		S.timer = setInterval(function () { if (!document.hidden) { ciclo(); } }, o.cada || 5000);
		w.addEventListener('resize', function () { if (S.ctrl) { S.ctrl.resize(); } });
		return { parar: function () { clearInterval(S.timer); } };
	}

	w.PallaVivo = {
		mapa: mapa, tramo: tramo, rango: rango, minutos: minutos, km: km, hace: hace, dist: dist, bearing: bearing, proyectar: proyectar,
		seguimiento: seguimiento, flota: flota, nombreCorto: nombreCorto, ico: ico, barra: barra, cabecera: cabecera, atribucion: atribucion, esc: esc, ok: ok
	};
}(window));
