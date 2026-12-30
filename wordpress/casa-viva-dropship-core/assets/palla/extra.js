/* Pa'llá Bici v2 · pantallas 08–26, comercio y calle. Pinta encima de ui.js. */
(function (w) {
	'use strict';
	var KEY = 'palla.v2.extra';
	var MARCA = '<svg viewBox="0 0 1000 1000" aria-hidden="true"><rect width="1000" height="1000" rx="220" fill="#FFC21A"/><path fill="#1A1714" fill-rule="evenodd" d="M600 240A160 160 0 0 1 760 400A160 160 0 0 1 600 560L390 560L390 732A28 28 0 0 1 362 760L268 760A28 28 0 0 1 240 732L240 268A28 28 0 0 1 268 240Z M615.67 386.42A14 14 0 0 1 615.67 413.58L407.4 465.65A14 14 0 0 1 390 452.07L390 347.93A14 14 0 0 1 407.4 334.35Z"/></svg>';
	var PATH = {
		atras: '<path d="M19 12H5M12 19l-7-7 7-7"/>',
		bici: '<circle cx="6" cy="17" r="3"/><circle cx="17" cy="17" r="3"/><path d="M6 17l4-7h3l2 3h3M11 10l1 4M9 7h3"/>',
		moto: '<circle cx="6" cy="16.5" r="2.8"/><circle cx="18" cy="16.5" r="2.8"/><path d="M6 16.5h6l3-5.5h-4M15 11l3 5.5M13 7h3l1 4"/>',
		auto: '<path d="M4 14l2-5h12l2 5v4h-2v-1H6v1H4z"/><circle cx="7.5" cy="14.5" r="1.2"/><circle cx="16.5" cy="14.5" r="1.2"/>',
		pin: '<path d="M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10z"/><circle cx="12" cy="11" r="1.6"/>',
		tel: '<path d="M8 3h3l1 4-2 1a12 12 0 0 0 6 6l1-2 4 1v3a2 2 0 0 1-2 2A16 16 0 0 1 6 5a2 2 0 0 1 2-2z"/>',
		chat: '<path d="M5 6h14a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H9l-4 3V7a1 1 0 0 1 1-1z"/>',
		nav: '<path d="M4 12l16-7-7 16-2-7-7-2z"/>',
		check: '<path d="M5 12.5l4.2 4.2L19 7"/>',
		reloj: '<circle cx="12" cy="12" r="8"/><path d="M12 8v5l3 2"/>',
		billete: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.2"/>',
		billetera: '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><circle cx="16" cy="14" r="1"/>',
		lista: '<path d="M7 3h10v18H7z"/><path d="M10 8h4M10 12h4M10 16h3"/>',
		ayuda: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.2 2.4c-.6.3-.7.8-.7 1.4V14"/><path d="M12 17h.01"/>',
		llave: '<path d="M14 7a4 4 0 1 0-3.5 6L4 19.5 6.5 22 13 15.5A4 4 0 0 0 14 7z"/>',
		rayo: '<path d="M13 3L5 14h6l-1 7 8-11h-6z"/>',
		lupa: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.2-4.2"/>',
		carne: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="11" r="2"/><path d="M5.5 16c.5-1.6 1.6-2.4 3-2.4s2.5.8 3 2.4M14 10h4M14 13h4"/>',
		play: '<circle cx="12" cy="12" r="8"/><path d="M10.5 9.5l5 2.5-5 2.5z" fill="currentColor" stroke="currentColor"/>',
		wifi: '<path d="M2 9a14 14 0 0 1 20 0"/><path d="M6 13a8 8 0 0 1 12 0"/><path d="M10 17a3 3 0 0 1 4 0"/><path d="M3 3l18 18"/>',
		gps: '<path d="M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10z"/><circle cx="12" cy="11" r="1.6"/>',
		campana: '<path d="M6 9a6 6 0 0 1 12 0c0 7 2 7 2 7H4s2 0 2-7"/><path d="M10 18a2 2 0 0 0 4 0"/>',
		garmin: '<rect x="8" y="3" width="8" height="18" rx="2"/><circle cx="12" cy="12" r="3"/>',
		bt: '<path d="M7 7l10 10-5 4V3l5 4L7 17"/>',
		subir: '<path d="M12 16V5M8 9l4-4 4 4"/><path d="M5 19h14"/>',
		recibo: '<path d="M7 3h10v18l-2-1.4L13 21l-2-1.4L9 21l-2-1.4L5 21V3z"/><path d="M9 8h6M9 12h6"/>',
		chev: '<path d="M9 6l6 6-6 6"/>',
		abajo: '<path d="M6 9l6 6 6-6"/>',
		qr: '<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><path d="M14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z"/>'
	};
	function ico(n) { return '<svg class="cvx-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (PATH[n] || '') + '</svg>'; }
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function miles(n) { return String(Math.round(+n || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
	function cupTexto(v) {
		var raw = String(v == null ? '' : v).replace(/\s*CUP\s*/ig, '').trim();
		if (!raw) { return ''; }
		if (/^\d{1,3}(\.\d{3})+$/.test(raw) || /^\d+$/.test(raw)) { return miles(+raw.replace(/\./g, '')) + ' CUP'; }
		return String(v);
	}
	function load() { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } }
	function save(d) { try { localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) {} }
	function data() {
		var d = load();
		d.veh = d.veh || { tipo: 'bici', peso: 74, altura: 1.76 };
		d.meta = d.meta || 5000;
		d.libreta = d.libreta || [];
		d.gastos = d.gastos || [];
		d.radar = d.radar || [];
		d.espera = d.espera || {};
		d.fotos = d.fotos || {};
		d.nocheManual = d.nocheManual || '';
		d.aceiteKm = d.aceiteKm || 0;
		d.cargaAl = d.cargaAl || 0;
		return d;
	}
	function put(patch) { var d = data(); Object.keys(patch).forEach(function (k) { d[k] = patch[k]; }); save(d); return d; }
	function comercio(o) {
		o = o || {};
		return {
			id: o.comercio_id || 'casa-viva',
			nombre: o.comercio_nombre || 'Casa Viva',
			dir: o.comercio_direccion || 'Conill A esq. 45 #864',
			wa: o.comercio_whatsapp || ((w.PALLA && w.PALLA.whatsapp) || ''),
			cierre: o.hora_cierre_efectivo || ((w.PALLA && w.PALLA.efectivoHora) || '4:00 p. m.')
		};
	}
	function paraTi(o) {
		if (!o) { return 0; }
		if (o.gana != null && o.gana !== '') { return +o.gana || 0; }
		if (o.money && o.money.gana != null) { return +o.money.gana || 0; }
		var fee = +(o.fee || (o.money && o.money.fee) || 0);
		var cut = +(o.pallaCut || (o.money && o.money.pallaCut) || 0);
		return Math.max(0, fee - cut);
	}
	function kmOf(m, o) {
		var t = (m.ofKm && o && m.ofKm[o.id]) || (m.practica ? '4,2 km' : '');
		var n = parseFloat(String(t).replace(',', '.'));
		return isFinite(n) ? n : 0;
	}
	function vehLabel(t) {
		return { bici: 'Bici', 'moto-e': 'Moto eléctrica', 'moto-gas': 'Moto gasolina', triciclo: 'Triciclo', carro: 'Carro', moto: 'Moto gasolina' }[t] || 'Bici';
	}
	function nocheOn() {
		var d = data();
		if (d.nocheManual === 'on') { return true; }
		if (d.nocheManual === 'off') { return false; }
		var h = new Date().getHours() + new Date().getMinutes() / 60;
		return h >= 19 || h < 6.5;
	}
	function applyNoche() {
		document.documentElement.classList.toggle('bici-noche', nocheOn());
		document.body.classList.toggle('bici-noche', nocheOn());
	}
	function tabs(actual) {
		var item = function (hash, ic, label, key) {
			return '<a class="cvx-tab" href="' + hash + '"' + (actual === key ? ' aria-current="page"' : '') + '>' + ico(ic) + '<span>' + esc(label) + '</span></a>';
		};
		return '<nav class="cvx-tabs" aria-label="Carreras">'
			+ item('#carreras', 'bici', 'Carreras', 'carreras')
			+ item('#dinero', 'billetera', 'Mi dinero', 'dinero')
			+ item('#tarifas', 'lista', 'Tarifas', 'tarifas')
			+ item('#ayuda', 'ayuda', 'Ayuda', 'ayuda') + '</nav>';
	}
	function topBar(back) {
		return '<header class="bx-top">' + (back ? '<a class="cvx-back" data-act="atras" href="' + esc(back) + '" aria-label="Atrás">' + ico('atras') + ' Atrás</a>' : '<span></span>')
			+ '<span class="bx-mark">' + MARCA + '</span></header>';
	}
	function page(m, body, tab, back, topHtml, extraClass) {
		applyNoche();
		var off = m.offline ? '<div class="bx-off" role="status">' + ico('wifi') + '<span>Sin señal · Quedó guardado y se envía al volver</span></div>' : '';
		return '<div class="cvx bx' + (extraClass ? ' ' + extraClass : '') + '">' + off + (m.practica ? '<div class="cvx-band cvx-band--prac" role="region"><span>Práctica</span><button type="button" data-act="p-salir">Salir</button></div>' : '')
			+ (topHtml || (back !== undefined ? topBar(back) : '')) + body
			+ (tab ? tabs(tab) : '')
			+ (m.toast ? '<div class="cvx-toast" role="status">' + esc(m.toast) + '</div>' : '') + '</div>';
	}
	function cta(label, act, extra) {
		extra = extra || {};
		return '<button type="button" class="cvx-btn" data-act="' + esc(act) + '"' + (extra.id ? ' data-id="' + esc(extra.id) + '"' : '') + (extra.v ? ' data-v="' + esc(extra.v) + '"' : '') + '>' + esc(label) + '</button>';
	}

	function pantallaVehiculo() {
		var d = data(), v = d.veh, t = v.tipo || 'bici';
		var src = '';
		try { var ss = document.querySelectorAll('script[src*="/palla/extra.js"], script[src*="extra.js"]'); src = ss.length ? ss[ss.length - 1].src.replace(/extra\.js.*$/, 'vehiculos/') : ''; } catch (eS) {}
		var card = function (k, file, lbl) {
			return '<button type="button" class="bx-veh' + (t === k ? ' is-on' : '') + '" data-act="v2-veh" data-v="' + k + '"><img src="' + src + file + '" alt="" width="56" height="40"><span>' + lbl + '</span></button>';
		};
		var fields = '';
		if (t === 'bici') {
			fields = '<p class="bici-kicker">Datos para bici (opcional)</p><div class="bx-2">'
				+ '<label>Peso<input id="v2-peso" inputmode="decimal" value="' + esc(v.peso || '') + '"><small>kg</small></label>'
				+ '<label>Altura<input id="v2-altura" inputmode="decimal" value="' + esc(v.altura || '') + '"><small>m</small></label></div>'
				+ '<p class="bici-kicker">Calculamos tus calorías, km y ganancia real por km.</p>';
		} else if (t === 'moto-e' || t === 'triciclo') {
			fields = '<p class="bici-kicker">Datos del vehículo (opcional)</p>'
				+ '<label class="bx-lab">Autonomía<input id="v2-auto" inputmode="decimal" value="' + esc(v.autonomia || '') + '"><small>km</small></label>'
				+ '<label class="bx-lab">Tipo de batería<input id="v2-bat" value="' + esc(v.bateria || '') + '"></label>'
				+ '<label class="bx-lab">Renta diaria<input id="v2-renta" inputmode="decimal" value="' + esc(v.renta || '') + '"><small>CUP</small></label>'
				+ '<button type="button" class="bx-ghost" data-act="v2-full">Salí al 100 %</button>';
		} else {
			fields = '<p class="bici-kicker">Datos del vehículo (opcional)</p><div class="bx-2">'
				+ '<label>Precio litro CUP<input id="v2-pcup" inputmode="decimal" value="' + esc(v.pcup || '') + '"></label>'
				+ '<label>Precio litro USD<input id="v2-pusd" inputmode="decimal" value="' + esc(v.pusd || '') + '"></label></div>'
				+ '<label class="bx-lab">Rendimiento<input id="v2-kml" inputmode="decimal" value="' + esc(v.kml || '') + '"><small>km/L</small></label>'
				+ '<label class="bx-lab">Cambio de aceite cada<input id="v2-aceite" inputmode="decimal" value="' + esc(v.aceite || '') + '"><small>km</small></label>'
				+ '<label class="bx-lab">Renta diaria<input id="v2-renta" inputmode="decimal" value="' + esc(v.renta || '') + '"><small>CUP</small></label>';
		}
		return page({}, '<main class="bx-main"><h1>Tu vehículo</h1><p class="bici-kicker">2 datos opcionales para darte más valor gratis</p>'
			+ '<div class="bx-vehs">' + card('bici', 'bici.svg', 'Bici') + card('moto-e', 'moto.svg', 'Moto eléctrica') + card('moto-gas', 'moto.svg', 'Moto gasolina') + card('triciclo', 'triciclo.svg', 'Triciclo') + card('carro', 'taxi-basico.svg', 'Carro') + '</div>'
			+ fields + cta('Guardar y seguir', 'v2-veh-guardar') + '</main>', '', '#ayuda');
	}
	function pantallaMant(m) {
		var d = data(), v = d.veh, snap = (w.PallaBici && w.PallaBici.snapshot) ? w.PallaBici.snapshot() : { km: 0 };
		var ganado = +String(((m.dinero || {}).earnedText) || '0').replace(/\./g, '') || 0;
		var gastoHoy = (d.gastos || []).filter(function (g) { return g.dia === hoyKey(); }).reduce(function (a, g) { return a + (+g.cup || 0); }, 0);
		var renta = +v.renta || 0;
		var fuel = 0;
		if ((v.tipo === 'moto-gas' || v.tipo === 'carro') && v.kml > 0 && v.pcup > 0) { fuel = Math.round((snap.km / v.kml) * v.pcup); }
		var neto = Math.max(0, ganado - fuel - renta - gastoHoy);
		var hucha = Math.round(neto * 0.04);
		var intervalo = +v.aceite || 1500;
		var faltan = Math.max(0, Math.round(intervalo - ((snap.km || 0) + (d.aceiteKm || 0))));
		var pct = Math.min(100, Math.round((((snap.km || 0) + (d.aceiteKm || 0)) * 100) / intervalo));
		return page(m, '<main class="bx-main"><h1>Mi vehículo</h1>'
			+ '<div class="bx-seg"><span class="is-on">' + esc(vehLabel(v.tipo)) + '</span><a href="#vehiculo">Cambiar</a></div>'
			+ '<section class="bx-card"><p class="bici-kicker">Ganancia neta hoy' + (fuel ? ' (tras gasolina)' : '') + '</p>'
			+ '<p class="bici-hero">' + miles(neto) + ' <small>CUP</small></p>'
			+ (fuel ? '<p class="bici-kicker">Gasolina hoy: -' + miles(fuel) + ' CUP · ' + esc(v.pcup) + ' CUP/L · ' + esc(v.kml) + ' km/L</p>' : '')
			+ '<div class="bx-line bx-line--fit"><span>Hucha mantenimiento</span><b class="bx-amt">Aparta ' + miles(hucha) + ' CUP hoy</b></div></section>'
			+ '<section class="bx-card"><div class="bx-line"><span>Cambio de aceite</span><b>Faltan ' + faltan + ' km</b></div>'
			+ '<div class="bici-bar"><i style="width:' + pct + '%"></i></div>'
			+ '<div class="bx-line"><span>Frenos y gomas</span><b>Al día · ' + miles((snap.km || 0) * 10) + ' km</b></div>'
			+ '<div class="bx-line"><span>Licencia y somatón</span><b>' + (v.vence ? esc(v.vence) : 'Anota la fecha en Tu vehículo') + '</b></div></section>'
			+ cta('Registrar recarga o gasto', 'v2-gasto') + '</main>', '', '#dinero');
	}
	function hoyKey() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
	function pantallaLibreta(m) {
		var d = data();
		var ganado = +String(((m.dinero || {}).earnedText) || '0').replace(/\./g, '') || 0;
		var extra = (d.libreta || []).filter(function (r) { return r.dia === hoyKey(); });
		var extraSum = extra.reduce(function (a, r) { return a + (+r.cup || 0); }, 0);
		var limpio = ganado + extraSum;
		var pct = Math.min(100, Math.round(limpio * 100 / (d.meta || 5000)));
		var rowsHoy = ((m.dinero && m.dinero.rows) || []).map(function (r) {
			return '<div class="bx-line"><span>' + esc((r.comercio_nombre || 'Casa Viva') + ' → ' + (r.zone || '')) + '<small>Pa\'llá</small></span><b>+' + esc(cupTexto(r.feeText || r.fee || '')) + '</b></div>';
		}).join('');
		var rowsEx = extra.map(function (r) {
			return '<div class="bx-line"><span>' + esc(r.nota || 'Carrera particular') + '<small>Por fuera</small></span><b>+' + miles(r.cup) + ' CUP</b></div>';
		}).join('');
		var snap = (w.PallaBici && w.PallaBici.snapshot) ? w.PallaBici.snapshot() : { km: 0 };
		var cupkm = snap.km > 0.2 ? Math.round(limpio / snap.km) : 0;
		return page(m, '<main class="bx-main"><h1>Mi libreta</h1>'
			+ '<section class="bx-card"><div class="bx-line"><span>Meta de hoy</span><b>' + pct + ' %</b></div>'
			+ '<p class="bici-kicker">' + miles(limpio) + ' / ' + miles(d.meta) + ' CUP limpios</p>'
			+ '<div class="bici-bar"><i style="width:' + pct + '%"></i></div>'
			+ '<label class="bx-lab">Cambiar meta<input id="v2-meta" inputmode="numeric" value="' + esc(d.meta) + '"></label>'
			+ '<button type="button" class="bx-ghost" data-act="v2-meta">Guardar meta</button></section>'
			+ '<section class="bx-card"><p>Tus mejores horas salen de tu historial en este teléfono.</p>'
			+ '<p class="bici-kicker">' + (cupkm ? ('Promedias ' + miles(cupkm) + ' CUP/km limpios.') : 'Cuando haya km y CUP, aquí verás el promedio.') + '</p></section>'
			+ '<div class="bx-line"><b>Hoy</b><span class="bici-kicker">Pa\'llá + Por fuera</span></div>'
			+ '<section class="bx-card">' + (rowsHoy + rowsEx || '<p class="bici-kicker">Todavía no hay carreras hoy.</p>') + '</section>'
			+ cta('+ Anotar carrera de afuera', 'v2-afuera') + '</main>', '', '#dinero');
	}
	function pantallaRadar(m) {
		var d = data(), chip = d.radarChip || 'calientes';
		var chips = [['calientes', 'Horas calientes'], ['ponchera', 'Poncheras'], ['carga', 'Carga'], ['alerta', 'Alertas']].map(function (c) {
			return '<button type="button" class="bx-chip' + (chip === c[0] ? ' is-on' : '') + '" data-act="v2-radar" data-v="' + c[0] + '">' + c[1] + '</button>';
		}).join('');
		var pins = (d.radar || []).filter(function (p) { return chip === 'calientes' || p.tipo === chip; });
		return page(m, '<main class="bx-radar"><div class="bx-chips bx-chips--row">' + chips + '</div>'
			+ '<div class="bici-mapfill cvx-mapa" style="position:relative;height:52dvh"><svg class="cvx-mapa-dibujo" viewBox="0 0 342 240" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="342" height="240" fill="#e6dfd3"/><path fill="#b9ced8" d="M0 0h342v72H0z"/><path fill="#e7e0d4" d="M0 58c36 16 78-10 128 4s86 22 128-2 86 10 86 10v170H0z"/><g fill="none" stroke="#d3cbbd" stroke-width="2.4"><path d="M0 96h342M0 124h342M0 152h342M0 180h342M0 208h342M36 70v170M84 70v170M132 70v170M180 70v170M228 70v170M276 70v170M324 70v170"/></g></svg><div data-mapa-inicio></div>'
			+ pins.map(function (p, i) { return '<span class="bx-pin" style="left:' + (20 + (i * 17) % 60) + '%;top:' + (24 + (i * 13) % 40) + '%">' + ico(p.tipo === 'carga' ? 'rayo' : 'llave') + '</span>'; }).join('')
			+ '</div><section class="bx-card" style="margin:12px"><b>Alta demanda ahora · Vedado y Playa</b>'
			+ '<p class="bici-kicker">Mejor franja hoy: 10 a. m.–2 p. m.</p>'
			+ '<button type="button" class="bx-ghost" data-act="v2-pin">Reportar ponchera o punto de carga ›</button></section></main>', 'carreras');
	}
	function pantallaGarmin() {
		return page({}, '<main class="bx-main"><h1>Mi Garmin y sensores</h1><p class="bici-kicker">Trae tus km, calorías y ascenso reales a Pa\'llá.</p>'
			+ '<section class="bx-card bx-g"><span>' + ico('garmin') + '</span><div><b>Garmin vía Strava</b> <em class="bx-reco">Recomendado</em><p>Sincroniza tu Garmin Edge automáticamente al terminar.</p></div></section>'
			+ '<section class="bx-card bx-g"><span>' + ico('bt') + '</span><div><b>Sensores Bluetooth</b><p>Conecta banda de pulso o cadencia en vivo.</p></div></section>'
			+ '<section class="bx-card bx-g"><span>' + ico('subir') + '</span><div><b>Subir archivo .fit o .gpx</b><p>Importa un recorrido desde tu teléfono.</p></div></section>'
			+ '<p class="bici-kicker">La conexión todavía no está activa. El GPS del teléfono ya mide tu día. No hay datos de ejemplo.</p>'
			+ cta('Conectar con Strava', 'v2-strava') + '</main>', '', '#dinero');
	}
	function pagoBadge(c) {
		var mny = (c && c.money) || {};
		var cierre = comercio(c).cierre;
		if (mny.prepaid) { return 'Pagado por Zelle · No cobrar'; }
		if (mny.transfer) { return 'Transferencia · No cobrar'; }
		if (mny.zero) { return (+mny.fee > 0) ? ('Solo mensajería · ' + (mny.feeText || '')) : ((mny.feeKnown === false) ? 'Mensajería por confirmar' : 'Sin cobro en puerta'); }
		var monto = mny.productsText || mny.chargeShort || '';
		return 'Llevar antes de las ' + cierre;
	}
	function usdTxt(n) {
		n = +n || 0;
		var t = Math.abs(n - Math.round(n)) < 0.005 ? String(Math.round(n)) : n.toFixed(2);
		return t + ' USD';
	}
	function valeItems(c) {
		c = c || {};
		var list = Array.isArray(c.structured_items) ? c.structured_items.filter(Boolean) : [];
		if (list.length) { return list; }
		return (c.items || []).map(function (line) {
			return { name: String(line || 'Artículo'), variation: '', quantity: 0, unit_price: 0, line_total: 0, image_url: c.foto || c.thumb || '', raw: true };
		});
	}
	function qrTexto(c) {
		c = c || {};
		return String(c.qr_url || c.vale_qr_url || ('CV-PEDIDO-' + (c.id || c.number || '')));
	}
	function valeEtapa(c) {
		if (!c) { return ''; }
		if (c.stage === 'route') { return 'Entregar'; }
		if (c.stage === 'delivered') { return 'Cobrar'; }
		if (c.stage === 'pickup') { return 'Recoger'; }
		return '';
	}
	function qrEtapa(c) {
		return c && c.stage === 'route' ? 'En ruta' : 'Listo para recoger';
	}
	function tituloItem(it) {
		if (!it) { return 'Artículo'; }
		if (it.raw) { return it.name || 'Artículo'; }
		return ((+it.quantity || 1) + '× ' + (it.name || 'Artículo'));
	}
	function precioItem(it) {
		if (!it || it.raw) { return ''; }
		var q = +it.quantity || 1;
		var u = +it.unit_price || 0;
		var t = +it.line_total || (u * q);
		if (!(u || t)) { return ''; }
		if (q > 1) { return usdTxt(u) + ' c/u = ' + usdTxt(t); }
		return usdTxt(t || u);
	}
	function clerkItem(it) {
		var t = tituloItem(it);
		var v = it && it.variation ? String(it.variation).split('·')[0].trim() : '';
		return v ? (t + ' (' + v + ')') : t;
	}
	function cifraFalta(mny) {
		if (!mny || mny.prepaid || mny.zero) { return false; }
		if (mny.productUsd === 0 || mny.productUsd === '0' || mny.productUsd === '0.00' || mny.amountDue === 0) { return false; }
		return !!mny.unknown;
	}
	function cobroCero(mny) {
		if (!mny || mny.prepaid) { return ''; }
		if (!(mny.zero || mny.productUsd === 0 || mny.productUsd === '0' || mny.productUsd === '0.00')) { return ''; }
		if (+mny.fee > 0) { return 'Producto pagado ($0) · Solo mensajería: ' + (mny.feeText || ''); }
		if (mny.feeKnown === false || (mny.feeText && String(mny.feeText).indexOf('por confirmar') !== -1)) { return 'Producto pagado ($0) · Mensajería por confirmar'; }
		return 'Ya pagado ($0) · Sin cobro en puerta';
	}
	function cobroVale(c) {
		var mny = (c && c.money) || {};
		if (mny.prepaid || mny.transfer) { return 'Pagado · No cobrar'; }
		if (cifraFalta(mny)) { return 'Pregunta a la tienda'; }
		if (cobroCero(mny)) { return cobroCero(mny); }
		return 'Cobrar ' + (mny.productsText || (mny.chargeShort && mny.chargeShort !== 'Nada' ? mny.chargeShort : '') || mny.charge || mny.bring || 'el efectivo');
	}
	function cifraUsd(n) {
		n = +n || 0;
		if (!(n > 0)) { return ''; }
		var dec = Math.abs(n - Math.round(n)) < 0.005 ? 0 : 2;
		var parts = n.toFixed(dec).split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
		return '$' + parts.join(',') + ' USD';
	}
	function cifraVale(c) {
		var mny = (c && c.money) || {};
		if (mny.prepaid || mny.transfer) { return 'No cobrar'; }
		if (cifraFalta(mny)) { return 'Pregunta'; }
		if (mny.zero || mny.productUsd === 0 || mny.productUsd === '0' || mny.productUsd === '0.00') {
			if (+mny.fee > 0) { return 'Solo mensajería: ' + (mny.feeText || ''); }
			if (mny.feeKnown === false || (mny.feeText && String(mny.feeText).indexOf('por confirmar') !== -1)) { return 'Mensajería por confirmar'; }
			return 'Sin cobro en puerta';
		}
		var prod = mny.products || {};
		if (+prod.USD > 0 && !(+prod.CUP > 0) && !(+prod.EUR > 0)) { return cifraUsd(prod.USD); }
		var raw = String(mny.productsText || (mny.chargeShort && mny.chargeShort !== 'Nada' ? mny.chargeShort : '') || mny.charge || mny.bring || '').trim();
		if (raw.indexOf('+') !== -1) { return raw; }
		var usd = raw.match(/\$?\s*(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d+(?:,\d+)?)\s*USD/i);
		if (usd) { return '$' + usd[1] + ' USD'; }
		return raw || 'el efectivo';
	}
	function horaAntes(c) {
		var cierre = String(comercio(c).cierre || '4:00 p. m.');
		cierre = cierre.replace(/\s*p\.\s*m\.?/i, ' p.m.').replace(/\s*a\.\s*m\.?/i, ' a.m.').trim();
		return 'Antes de las ' + cierre;
	}
	function captionItem(it) {
		var nom = (it && it.name) || 'Artículo';
		var v = it && it.variation ? String(it.variation).trim() : '';
		return v ? (nom + ' · ' + v) : nom;
	}
	function cobroClerk(c) {
		var mny = (c && c.money) || {};
		var co = comercio(c);
		if (mny.prepaid || mny.transfer) { return 'Pagado · No cobrar'; }
		if (cifraFalta(mny)) { return 'Pregunta a la tienda · Para ' + co.nombre; }
		if (cobroCero(mny)) { return cobroCero(mny) + ' · Para ' + co.nombre; }
		var monto = mny.productsText || (mny.chargeShort && mny.chargeShort !== 'Nada' ? mny.chargeShort : '') || mny.charge || mny.bring || '';
		return (monto ? monto + ' · ' : '') + 'Para ' + co.nombre;
	}
	function mensajeroDe(m, c) {
		return (c && c.mensajero_nombre) || (m && m.hoy && m.hoy.yo && m.hoy.yo.name) || 'Mensajero';
	}
	function filaItem(it) {
		var foto = it && it.image_url ? '<img src="' + esc(it.image_url) + '" alt="">' : '<span class="bx-ph">' + ico('lista') + '</span>';
		var precio = precioItem(it);
		var inner = foto
			+ '<div><b>' + esc(tituloItem(it)) + '</b>'
			+ (it && it.variation ? '<p class="bici-kicker">' + esc(it.variation) + '</p>' : '')
			+ (precio ? '<p class="bici-kicker">' + esc(precio) + '</p>' : '')
			+ '</div>';
		if (it && it.image_url) {
			return '<button type="button" class="bx-prod bx-prod--foto" data-act="vale-foto" data-src="' + esc(it.image_url) + '" data-cap="' + esc(captionItem(it)) + '">' + inner + '</button>';
		}
		return '<div class="bx-prod">' + inner + '</div>';
	}
	function topBarValeQr(back) {
		return '<header class="bx-top"><a class="cvx-back" data-act="atras" href="' + esc(back) + '" aria-label="Volver al vale">' + ico('atras') + ' Volver al vale</a>'
			+ '<span class="bx-mark">' + MARCA + '</span></header>';
	}
	function paintQr() {
		var canvas = document.querySelector('canvas[data-vale-qr]');
		if (!canvas || !w.CVQRCode || canvas.getAttribute('data-painted') === '1') { return; }
		var text = canvas.getAttribute('data-vale-qr') || '';
		if (!text) { return; }
		try {
			w.CVQRCode.toCanvas(canvas, text, { width: 240, margin: 2, errorCorrectionLevel: 'M', color: { dark: '#000000', light: '#FFFFFF' } });
			canvas.setAttribute('data-painted', '1');
		} catch (eQr) {}
	}
	var fotoLb = { scale: 1, x: 0, y: 0, lastTap: 0, pinch0: 0, scale0: 1, pan: null, moved: false };
	function fotoNodo() { return document.getElementById ? document.getElementById('bx-foto-lb') : null; }
	function fotoImg() { var n = fotoNodo(); return n ? n.querySelector('img') : null; }
	function fotoPintar() {
		var img = fotoImg();
		if (!img) { return; }
		img.style.transform = 'translate(' + fotoLb.x + 'px,' + fotoLb.y + 'px) scale(' + fotoLb.scale + ')';
	}
	function fotoTope(n, a, b) { return Math.max(a, Math.min(b, n)); }
	function fotoCerrar() {
		var n = fotoNodo();
		if (n && n.parentNode) { n.parentNode.removeChild(n); }
		fotoLb.scale = 1; fotoLb.x = 0; fotoLb.y = 0; fotoLb.pan = null; fotoLb.pinch0 = 0;
		if (document.body && document.body.classList) { document.body.classList.remove('bx-foto-abierta'); }
	}
	function fotoDist(a, b) {
		var dx = a.clientX - b.clientX, dy = a.clientY - b.clientY;
		return Math.sqrt(dx * dx + dy * dy);
	}
	function fotoGestos(root) {
		var stage = root.querySelector('.bx-foto-stage');
		if (!stage) { return; }
		stage.addEventListener('touchstart', function (e) {
			fotoLb.moved = false;
			if (e.touches.length === 2) {
				fotoLb.pinch0 = fotoDist(e.touches[0], e.touches[1]);
				fotoLb.scale0 = fotoLb.scale;
				fotoLb.pan = null;
			} else if (e.touches.length === 1) {
				fotoLb.pan = { x: e.touches[0].clientX, y: e.touches[0].clientY, ox: fotoLb.x, oy: fotoLb.y };
			}
		}, { passive: true });
		stage.addEventListener('touchmove', function (e) {
			if (e.touches.length === 2 && fotoLb.pinch0) {
				e.preventDefault();
				fotoLb.moved = true;
				var d = fotoDist(e.touches[0], e.touches[1]);
				fotoLb.scale = fotoTope(fotoLb.scale0 * (d / fotoLb.pinch0), 1, 4);
				if (fotoLb.scale === 1) { fotoLb.x = 0; fotoLb.y = 0; }
				fotoPintar();
			} else if (e.touches.length === 1 && fotoLb.pan && fotoLb.scale > 1) {
				e.preventDefault();
				var dx = e.touches[0].clientX - fotoLb.pan.x;
				var dy = e.touches[0].clientY - fotoLb.pan.y;
				if (Math.abs(dx) + Math.abs(dy) > 6) { fotoLb.moved = true; }
				fotoLb.x = fotoLb.pan.ox + dx;
				fotoLb.y = fotoLb.pan.oy + dy;
				fotoPintar();
			}
		}, { passive: false });
		stage.addEventListener('touchend', function (e) {
			if (e.touches.length < 2) { fotoLb.pinch0 = 0; }
			if (e.touches.length === 0) { fotoLb.pan = null; }
			if (e.changedTouches && e.changedTouches.length === 1 && !fotoLb.moved && (!e.touches || !e.touches.length)) {
				var now = Date.now();
				if (now - fotoLb.lastTap < 280) {
					fotoLb.scale = fotoLb.scale > 1.05 ? 1 : 2.2;
					fotoLb.x = 0; fotoLb.y = 0;
					fotoPintar();
					fotoLb.lastTap = 0;
				} else {
					fotoLb.lastTap = now;
				}
			}
		});
		root.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('.bx-foto-cerrar')) { fotoCerrar(); return; }
			if (e.target.closest && e.target.closest('img')) { return; }
			if (!fotoLb.moved) { fotoCerrar(); }
		});
	}
	function fotoAbrir(src, cap) {
		if (!src || !document.body) { return; }
		fotoCerrar();
		var wrap = document.createElement('div');
		wrap.id = 'bx-foto-lb';
		wrap.className = 'bx-foto-lb';
		wrap.setAttribute('role', 'dialog');
		wrap.setAttribute('aria-modal', 'true');
		wrap.setAttribute('aria-label', cap || 'Foto del artículo');
		wrap.innerHTML = '<button type="button" class="bx-foto-cerrar" data-act="vale-foto-cerrar">← Cerrar</button>'
			+ '<div class="bx-foto-stage"><img src="' + esc(src) + '" alt="' + esc(cap || '') + '" draggable="false"></div>'
			+ '<p class="bx-foto-cap">' + esc(cap || '') + '</p>';
		document.body.appendChild(wrap);
		fotoLb.scale = 1; fotoLb.x = 0; fotoLb.y = 0; fotoLb.lastTap = 0;
		if (document.body.classList) { document.body.classList.add('bx-foto-abierta'); }
		fotoGestos(wrap);
		var btn = wrap.querySelector('.bx-foto-cerrar');
		if (btn && btn.focus) { btn.focus(); }
	}
	function pantallaVale(m) {
		var c = m.carrera || {};
		var cu = c.customer || {};
		var mny = c.money || {};
		var co = comercio(c);
		var items = valeItems(c);
		var wa = cu.phone ? ('https://wa.me/' + String(cu.phone).replace(/\D/g, '')) : '';
		var tel = cu.phone ? ('tel:+' + String(cu.phone).replace(/\D/g, '')) : '';
		var stage = valeEtapa(c);
		var n = items.length;
		var headArt = n > 1 ? ('Artículos (' + n + ')') : 'Artículos';
		var prepaid = !!(mny.prepaid || mny.transfer);
		var cero = !prepaid && !!(mny.zero || cobroCero(mny));
		var cobroSub = prepaid ? 'Pagado' : (cero ? ( (+mny.fee > 0 || mny.feeKnown === false) ? 'Producto pagado ($0)' : 'Ya pagado ($0)' ) : 'Para la tienda');
		return page(m, '<main class="bx-main bx-vale"><div class="bx-vale-head"><h1>Vale #' + esc(c.number || '') + '</h1>'
			+ (stage ? '<span class="bx-pill">' + stage + '</span>' : '')
			+ '<a class="bx-qr-btn" href="#vale-qr/' + esc(c.id) + '">' + ico('qr') + 'Ver QR</a></div>'
			+ '<section class="bx-card bx-cobro"><p class="bx-cobro-sub">' + cobroSub + '</p>'
			+ '<p class="bx-cobro-cifra">' + esc(cifraVale(c)) + '</p>'
			+ (prepaid ? '' : '<p class="bx-antes">' + ico('reloj') + ' ' + esc(horaAntes(c)) + '</p>')
			+ '<div class="bx-line"><span>Tu mensajería</span><b>' + miles(paraTi(c)) + ' CUP</b></div></section>'
			+ '<section class="bx-card bx-arts"><p class="bici-kicker">' + esc(headArt) + '</p>'
			+ '<p class="bx-tienda">' + esc(co.nombre) + '</p>'
			+ (items.map(filaItem).join('') || '<p class="bici-kicker">Sin artículos en este vale.</p>')
			+ '</section>'
			+ '<section class="bx-card bx-cli"><b class="bx-cli-nom">' + esc(cu.name || 'Cliente') + '</b><p class="bx-cli-dir">' + esc([cu.address, cu.zone].filter(Boolean).join(' · ')) + '</p>'
			+ (cu.reference ? '<p class="bx-cli-ref">Ref: ' + esc(cu.reference) + '</p>' : '')
			+ '<div class="bici-icons">' + (tel ? '<a href="' + esc(tel) + '">' + ico('tel') + 'Llamar</a>' : '') + (wa ? '<a href="' + esc(wa) + '" target="_blank" rel="noopener">' + ico('chat') + 'WhatsApp</a>' : '')
			+ '<a href="' + esc(m.llegar || '#') + '" target="_blank" rel="noopener">' + ico('nav') + 'Cómo llegar</a></div></section>'
			+ '<a class="bx-link" href="#algo/' + esc(c.id) + '">¿Algo pasó? Reportar problema ›</a>'
			+ '<a class="cvx-btn" href="#carrera/' + esc(c.id) + '">Volver al mapa</a></main>', '', '#carrera/' + c.id, undefined, 'bici-vale-page');
	}
	function pantallaValeQr(m) {
		var c = m.carrera || {};
		var co = comercio(c);
		var items = valeItems(c);
		var payload = qrTexto(c);
		var volver = '#pedido/' + (c.id || '');
		return page(m, '<main class="bx-main bx-vale-qr"><h1>QR del Vale #' + esc(c.number || c.id || '') + '</h1>'
			+ '<p class="bici-kicker">Muéstralo al dependiente de ' + esc(co.nombre) + '</p>'
			+ '<section class="bx-card bx-qr-card"><div class="bx-qr-quiet"><canvas data-vale-qr="' + esc(payload) + '" width="240" height="240" aria-label="QR del vale #' + esc(c.number || '') + '"></canvas></div>'
			+ '<p class="bx-qr-id">#' + esc(c.number || c.id || '') + '</p>'
			+ '<p class="bx-pill">' + esc(qrEtapa(c)) + '</p>'
			+ '<div class="bx-qr-div"></div>'
			+ '<div class="bx-line bx-line--top"><span>Artículos</span><b>' + esc(items.map(clerkItem).join(' · ') || 'Pedido') + '</b></div>'
			+ '<div class="bx-line bx-line--top"><span>Cobro en puerta</span><b>' + esc(cobroClerk(c)) + '</b></div>'
			+ '<div class="bx-line"><span>Mensajero</span><b>' + esc(mensajeroDe(m, c)) + '</b></div></section>'
			+ '<a class="bx-ghost bx-cerrar" href="' + esc(volver) + '">Cerrar</a></main>', '', volver, topBarValeQr(volver), 'bici-vale-qr-page');
	}
	function pantallaAlgo(m) {
		var c = m.carrera || {};
		var d = data();
		var left = 0;
		if (d.espera[c.id]) { left = Math.max(0, Math.ceil((d.espera[c.id] - Date.now()) / 1000)); }
		var fila = function (ic, t, s, act) {
			return '<button type="button" class="bx-card bx-fila" data-act="' + act + '" data-id="' + esc(c.id) + '"><span class="bx-ic">' + ico(ic) + '</span><span><b>' + t + '</b><small>' + s + '</small></span><span>›</span></button>';
		};
		var espera = left ? '<p class="bx-badge">Espera en curso · ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') + '</p>' : '';
		return page(m, '<main class="bx-main"><h1>¿Algo pasó con #' + esc(c.number || '') + '?</h1><p class="bici-kicker">Toca lo que ocurrió y avisamos a la tienda.</p>'
			+ espera
			+ fila('tel', 'El cliente no responde', left ? 'Espera en curso' : 'Inicia espera de 10 min', 'v2-espera')
			+ fila('billete', 'Problema con el pago', 'Falta efectivo o pide transferencia', 'algo-problema')
			+ fila('pin', 'Dirección incorrecta', 'Ajustar punto o llamar', 'v2-dir')
			+ fila('llave', 'Tuve una avería', 'Pasar carrera a un compañero', 'algo-pasar')
			+ '<a class="cvx-btn" href="' + esc(m.escribir || '#') + '" target="_blank" rel="noopener">Escribir a la tienda</a></main>', '', '#carrera/' + c.id);
	}
	function pantallaCobro(m) {
		var deps = (m.carreras || []).filter(function (c) { return c.stage === 'delivered' && c.needsDeposit; });
		var c = m.carrera || deps[0] || m.carrera || {};
		var grupos = {};
		(deps.length ? deps : [c]).forEach(function (x) {
			if (!x || !x.id) { return; }
			var n = comercio(x).nombre;
			grupos[n] = grupos[n] || { usd: 0, cup: 0, ids: [] };
			var bring = (x.money && x.money.bring) || x.depositAmountText || '';
			var usd = /([\d.,]+)\s*USD/.exec(bring);
			if (usd) { grupos[n].usd += parseFloat(usd[1].replace(',', '.')) || 0; }
			grupos[n].ids.push(x);
		});
		var names = Object.keys(grupos);
		var first = names[0] || comercio(c).nombre;
		var g = grupos[first] || { usd: 0 };
		var ganado = paraTi(c);
		return page(m, '<main class="bx-main">'
			+ '<div class="bici-steps"><span class="is-done">1 Recoger</span><span class="is-done">2 Entregar</span><span class="is-on">3 Cobrar</span></div>'
			+ '<section class="bx-card"><p class="bici-kicker">Efectivo cobrado para la tienda</p>'
			+ '<p class="bici-hero">' + (g.usd ? String(g.usd).replace('.', ',') : esc((c.money && (c.money.productsText || c.money.bring)) || '0')) + ' <small>USD</small></p>'
			+ '<p class="bx-badge">' + ico('reloj') + ' Llevar antes de las ' + esc(comercio(c).cierre) + '</p></section>'
			+ (names.length > 1 ? names.map(function (n) { return '<div class="bx-line"><span>' + esc(n) + '</span><b>' + grupos[n].usd + ' USD</b></div>'; }).join('') : '')
			+ '<div class="bx-line"><span>Tu mensajería ganada</span><b>+' + miles(ganado) + ' CUP</b></div>'
			+ '<section class="bx-card"><p>Al entregar en caja pide tu confirmación para dejar tu saldo en 0 USD.</p></section>'
			+ '<button type="button" class="cvx-btn" data-act="depositar-preguntar" data-id="' + esc(c.id || '') + '">Entregué el efectivo en tienda</button></main>');
	}
	function pantallaOffline(m) {
		var c = (m.carreras && m.carreras[0]) || m.carrera || {};
		var cu = c.customer || {};
		var mny = c.money || {};
		return page(m, '<main class="bx-main"><div class="bx-line"><h1>#' + esc(c.number || '') + '</h1><span class="bx-pill">Guardado en tu teléfono</span></div>'
			+ '<section class="bx-card"><b>#' + esc(c.number || '') + ' · ' + esc(cu.name || '') + '</b>'
			+ '<p>' + ico('pin') + ' ' + esc(cu.address || '') + '</p>'
			+ '<p class="bici-kicker">Cobrar</p><p class="bici-hero">' + esc(cobroCero(mny) || mny.productsText || mny.chargeShort || '') + '</p>'
			+ (cu.phone ? '<a class="bx-ghost" href="tel:+' + esc(String(cu.phone).replace(/\D/g, '')) + '">Llamar</a>' : '') + '</section>'
			+ '<a class="bx-link" href="#pedido/' + esc(c.id || '') + '">Ver vale guardado ›</a>'
			+ '<button type="button" class="cvx-btn" data-act="entregado" data-id="' + esc(c.id || '') + '">Marcar entregado (sin señal)</button></main>');
	}
	function pantallaCheck(m) {
		var gps = !(w.PallaBici && w.PallaBici.snapshot && w.PallaBici.snapshot().denied);
		return page(m, '<main class="bx-main"><h1>Listo para salir</h1><p class="bici-kicker">Revisa estos 2 puntos para no perder carreras.</p>'
			+ '<section class="bx-card bx-g"><span>' + ico('gps') + '</span><div><b>Ubicación GPS</b><p>Te ubicamos en el mapa y medimos tus km.</p></div><em class="' + (gps ? 'ok' : '') + '">' + (gps ? 'Activa' : 'Falta') + '</em></section>'
			+ '<section class="bx-card bx-g"><span>' + ico('campana') + '</span><div><b>Sonido de carreras</b><p>Asegura volumen alto y avisos encendidos.</p></div><em>Probar</em></section>'
			+ cta('Probar sonido ahora', 'v2-sonido') + '</main>', '', '#carreras');
	}
	function pantallaAnotado(m) {
		var p = m.pending || {};
		var o = p.offer || {};
		var left = 0;
		if (p.endsAt) { left = Math.max(0, Math.ceil((p.endsAt - Date.now()) / 1000)); }
		else if (p.since) { left = Math.max(0, 10 - Math.floor((Date.now() - p.since) / 1000)); }
		var pct = Math.max(0, Math.min(100, left * 10));
		return page(m, '<main class="bx-main bx-center"><p class="bx-pill">#' + esc(o.number || p.number || '') + ' · ' + esc(comercio(o).nombre) + ' → ' + esc((o.zone || '').split(',')[0]) + ' · Para ti ' + miles(paraTi(o)) + ' CUP</p>'
			+ '<div class="bx-ring" style="--p:' + pct + '"><b>' + left + ' <small>s</small></b></div>'
			+ '<h1>Anotado</h1><p class="bici-kicker">Se decide en unos segundos. Si la coge otro compañero, quedas de reserva.</p>'
			+ '<button type="button" class="bx-link" data-act="v2-cancelar">Cancelar solicitud</button></main>');
	}
	function pantallaPasar(m) {
		var c = m.carrera || {};
		var list = (m.companeros || []).filter(function (p) { return !p.pausado; }).slice(0, 6);
		if (!list.length && m.practica) {
			list = [{ id: 11, name: 'Pedri', vehiculo: 'bici' }, { id: 12, name: 'Aldo', vehiculo: 'moto' }, { id: 13, name: 'Raydel', vehiculo: 'bici' }];
		}
		var elegido = m.form && m.form.to;
		var rows = list.map(function (p) {
			var on = String(elegido) === String(p.id);
			var ini = String(p.name || '?').charAt(0).toUpperCase();
			return '<button type="button" class="bx-card bx-fila' + (on ? ' is-on' : '') + '" data-act="pasar-a" data-v="' + esc(p.id) + '"><span class="bx-av">' + esc(ini) + '</span><span><b>' + esc(p.name) + '</b><small>' + esc(vehLabel(p.vehiculo) + (p.metros ? ' · a ' + p.metros : '')) + '</small></span><i class="bx-radio' + (on ? ' is-on' : '') + '"></i></button>';
		}).join('') || '<p class="bici-kicker">No hay compañeros disponibles cerca.</p>';
		var nom = '';
		list.forEach(function (p) { if (String(p.id) === String(elegido)) { nom = p.name; } });
		return page(m, '<main class="bx-main"><h1>Pasar carrera #' + esc(c.number || '') + '</h1><p class="bici-kicker">Elige un compañero disponible cerca de ti.</p>'
			+ rows + '<p class="bici-kicker">La tienda recibe aviso automático del cambio.</p>'
			+ '<button type="button" class="cvx-btn" data-act="pasar" data-id="' + esc(c.id) + '"' + (elegido ? '' : ' disabled') + '>Pasar carrera' + (nom ? ' a ' + esc(nom) : '') + '</button></main>', '', '#algo/' + c.id);
	}
	function pantallaEntrar(m) {
		return page(m, '<main class="bx-main bx-center"><span class="bx-logo">' + MARCA + '</span><h1>Pa\'llá</h1><p class="bici-kicker">Coges, llevas, cobras. Sin enredos.</p>'
			+ '<section class="bx-card"><label class="bx-lab">Tu número de móvil<input id="pl-tel" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="12" placeholder="+53 5 123 4567" value="' + esc(m.entrarTel || '') + '"></label>'
			+ '<p class="bici-kicker">Te enviamos un código rápido para entrar.</p></section>'
			+ '<section class="bx-card bx-g"><span>' + ico('carne') + '</span><div><b>¿Eres mensajero nuevo?</b><p>Después solo subes una foto de tu carné para activar tu cuenta.</p></div></section>'
			+ cta('Recibir código', 'codigo') + '</main>');
	}
	function pantallaRevision(m) {
		return page(m, '<main class="bx-main bx-center"><div class="bx-line" style="justify-content:center;gap:8px"><span class="bx-mark">' + MARCA + '</span><b>Pa\'llá</b></div>'
			+ '<div class="bx-clock">' + ico('reloj') + '</div>'
			+ '<h1>Tu cuenta está en revisión</h1><p class="bici-kicker">Recibimos tu carné. Te avisamos por WhatsApp en cuanto te activemos para recibir carreras.</p>'
			+ '<section class="bx-card"><div class="bx-line"><span>' + ico('check') + ' Móvil verificado</span></div>'
			+ '<div class="bx-line"><span>' + ico('check') + ' Foto de carné recibida</span></div>'
			+ '<div class="bx-line"><span>Aprobación de Pa\'llá</span><em>En revisión</em></div></section>'
			+ '<a class="bx-link" href="' + esc((m.C && m.C.whatsapp) ? ('https://wa.me/' + m.C.whatsapp) : '#') + '">Escribir a soporte ›</a>'
			+ '<button type="button" class="cvx-btn" data-act="probar">Probar una carrera mientras esperas</button></main>');
	}
	function pantallaParte(m) {
		var p = (m.hoy && m.hoy.parteApp) || null;
		var tope = p && p.tope != null ? +p.tope : 0;
		var avisoN = p && (p.avisoN != null || p.aviso != null) ? +(p.avisoN != null ? p.avisoN : p.aviso) : null;
		var pend = p ? Math.max(0, +(p.pendiente || 0)) : 0;
		var pct = tope > 0 ? Math.min(100, Math.round(pend * 1000 / tope) / 10) : 0;
		var rows = ((m.dinero && m.dinero.rows) || []).map(function (r) {
			var cut = Math.min(500, Math.round(((+String(r.feeText || '0').replace(/\D/g, '') || 0) * 0.1) / 10) * 10);
			return '<div class="bx-line bx-line--top"><span>#' + esc(r.number || '') + ' · ' + esc((r.comercio_nombre || 'Casa Viva') + ' → ' + (r.zone || '')) + '<small>Hoy</small></span><b class="bx-amt">' + miles(cut || 250) + ' CUP</b></div>';
		}).join('') || '<p class="bici-kicker">Cuando cierres carreras, aquí sale de cuáles viene la parte.</p>';
		var barra = (p && tope > 0)
			? ('<section class="bx-card"><p class="bici-kicker">Saldo pendiente</p><p class="bici-hero">' + miles(pend) + ' <small>CUP</small></p>'
				+ '<div class="bici-bar"><i style="width:' + pct + '%"></i></div>'
				+ '<p class="bici-kicker">' + miles(pend) + ' / ' + miles(tope) + ' CUP'
				+ (avisoN != null ? (' · Aviso a los ' + miles(avisoN)) : '') + '</p></section>')
			: '<p class="bici-kicker">La parte de Pa\'llá aparece cuando la tienda la tiene activa.</p>';
		return page(m, '<main class="bx-main"><h1>Parte de Pa\'llá</h1>'
			+ barra
			+ '<p class="bici-kicker">De qué carreras sale</p><section class="bx-card">' + rows + '</section>'
			+ cta('Pagar ahora (Transfermóvil o tienda)', 'v2-pagar') + '</main>', '', '#dinero');
	}
	function pantallaAyuda(m) {
		return page(m, '<main class="bx-main"><h1>Ayuda</h1>'
			+ '<section class="bx-card"><p class="bici-kicker">Preguntas rápidas</p>'
			+ '<details class="bx-line"><summary>¿Cómo funcionan los 10 segundos?</summary><p class="bici-kicker">Tocas La cojo y quedas anotado. En unos segundos se decide. Si otro la coge, quedas de reserva.</p></details>'
			+ '<details class="bx-line"><summary>¿Cuándo entrego el efectivo en tienda?</summary><p class="bici-kicker">El mismo día, antes de las 4:00 p. m. CUP y USD no se mezclan.</p></details>'
			+ '<details class="bx-line"><summary>¿Cómo conecto mi Garmin o sensores?</summary><p class="bici-kicker">Abre Mi Garmin y sensores. La conexión todavía no está activa; el GPS del teléfono ya mide tu día.</p></details></section>'
			+ '<button type="button" class="bx-card bx-fila" data-act="probar"><span class="bx-ic">' + ico('play') + '</span><span><b>Probar una carrera</b><small>Práctica, sin dinero real</small></span><span>›</span></button>'
			+ '<a class="bx-line" href="#vehiculo"><span>Tu vehículo</span><span>›</span></a>'
			+ '<a class="bx-line" href="#mantenimiento"><span>Mi vehículo y mantenimiento</span><span>›</span></a>'
			+ '<a class="bx-line" href="#libreta"><span>Mi libreta</span><span>›</span></a>'
			+ '<a class="bx-line" href="#ajustes"><span>Mis zonas y horario</span><span>›</span></a>'
			+ '<a class="bx-line" href="#checklist"><span>Listo para salir</span><span>›</span></a>'
			+ '<button type="button" class="bx-line" data-act="v2-noche"><span>Modo noche</span><span>' + (nocheOn() ? 'Sí' : 'No') + '</span></button>'
			+ ((m.hoy && m.hoy.tester) || m.practica ? '<button type="button" class="bx-line" data-act="palla-demo-update"><span>Ver aviso de actualización</span><span>›</span></button>' : '')
			+ '<a class="cvx-btn" href="' + esc(m.escribir || '#') + '" target="_blank" rel="noopener">Escribir a la tienda</a></main>', 'ayuda');
	}
	function pantallaZonas(m) {
		var elegidas = m.zonas || [];
		var todas = (m.todasZonas && m.todasZonas.length) ? m.todasZonas : ['Vedado', 'Playa', 'Centro Habana', 'Miramar', 'Cerro', 'Plaza'];
		var chips = todas.map(function (z) {
			var on = elegidas.indexOf(z) !== -1;
			return '<button type="button" class="bx-chip' + (on ? ' is-on' : '') + '" data-act="chip" data-zona="' + esc(z) + '" aria-pressed="' + on + '">' + esc(z) + '</button>';
		}).join('');
		return page(m, '<main class="bx-main"><h1>Mis zonas y horario</h1><p class="bici-kicker">Zonas donde trabajas</p><div class="bx-chips">' + chips + '</div>'
			+ '<section class="bx-card"><div class="bx-line"><span>Solo mis zonas</span><button type="button" class="cvx-switch" id="pl-solo" data-act="solo" role="switch" aria-pressed="' + (m.solo ? 'true' : 'false') + '"><i></i></button></div>'
			+ '<p class="bici-kicker">Activado: solo te suenan carreras de tus zonas. Desactivado: te suena todo, con prioridad en tus zonas.</p></section>'
			+ '<p class="bici-kicker">Horario</p><section class="bx-card"><div class="bx-line"><span>' + ico('reloj') + ' Me desconecto a las</span><input id="pl-hasta" class="cvx-hora" type="time" value="' + esc(m.hasta || '23:30') + '"></div></section>'
			+ cta('Guardar', 'ajustes-guardar') + '</main>', '', '#ayuda');
	}
	function pantallaTarifasV2(m) {
		var q = String(m.tarifaQ || '').toLowerCase();
		var rows = (m.tarifas || []).filter(function (r) { return r && r.z; });
		var grupos = {};
		rows.forEach(function (r) {
			if (q && String(r.z).toLowerCase().indexOf(q) === -1 && String(r.m).toLowerCase().indexOf(q) === -1) { return; }
			(grupos[r.m] = grupos[r.m] || []).push(r);
		});
		var munis = Object.keys(grupos).sort();
		var abierto = m.muniAbierto || munis[0] || '';
		var chips = munis.map(function (muni) {
			return '<button type="button" class="bx-chip' + (abierto === muni ? ' is-on' : '') + '" data-act="muni" data-v="' + esc(muni) + '">' + esc(muni) + '</button>';
		}).join('');
		var html = munis.map(function (muni) {
			var open = abierto === muni || !!q;
			var subs = open ? grupos[muni].map(function (r) {
				return '<div class="bx-line"><span>' + esc(r.z) + '</span><b>' + miles(r.fee) + ' CUP</b></div>';
			}).join('') : '';
			return '<section class="bx-muni-card"><button type="button" data-act="muni" data-v="' + esc(muni) + '" aria-expanded="' + open + '"><span>' + esc(muni) + '</span><span aria-hidden="true">' + ico(open ? 'abajo' : 'chev') + '</span></button>' + subs + '</section>';
		}).join('') || '<p class="bici-kicker">No hay tarifas para esa búsqueda.</p>';
		return page(m, '<main class="bx-main"><h1>Tarifas</h1>'
			+ '<div class="bici-busca"><span aria-hidden="true">' + ico('lupa') + '</span><input id="pl-tarifa" type="search" value="' + esc(m.tarifaQ || '') + '" data-act="busca-tarifa" placeholder="Busca tu reparto o municipio" aria-label="Busca tu reparto o municipio"></div>'
			+ (chips ? '<div class="bx-chips bx-chips--row">' + chips + '</div>' : '')
			+ html + '</main>', 'tarifas');
	}
	function netoPill(m, o) {
		var v = data().veh, km = kmOf(m, o) * 2;
		if ((v.tipo === 'moto-gas' || v.tipo === 'carro') && v.kml > 0 && v.pcup > 0 && km) {
			var fuel = Math.round((km / v.kml) * v.pcup);
			return '<p class="bx-pill">~' + miles(Math.max(0, paraTi(o) - fuel)) + ' CUP limpios</p>';
		}
		if ((v.tipo === 'moto-e' || v.tipo === 'triciclo') && v.autonomia > 0 && km) {
			return '<p class="bx-pill">Te sobran ' + Math.max(0, Math.round(v.autonomia - km)) + ' km de carga</p>';
		}
		return '';
	}
	function multiPills(m) {
		var list = (m.carreras || []).filter(function (c) { return c.stage === 'pickup' || c.stage === 'route'; });
		if (list.length < 2) { return ''; }
		return '<div class="bx-multi">' + list.map(function (c) {
			return '<a class="bx-pill" href="#carrera/' + esc(c.id) + '">#' + esc(c.number) + '</a>';
		}).join('<span>·</span>') + '</div>';
	}
	function patchOferta(html, m) {
		var o = (m.offers && m.offers[0]) || {};
		var pill = netoPill(m, o);
		if (pill && html.indexOf('bici-hero') !== -1) {
			html = html.replace('</p>\n\t\t\t+ \'<div class="bici-metrics">', '</p>' + pill + '<div class="bici-metrics">');
			html = html.replace(/(<p class="bici-hero">[\s\S]*?<\/p>)/, '$1' + pill);
		}
		html = html.replace('Carrera nueva · Bici', 'Carrera nueva · ' + vehLabel(data().veh.tipo));
		html = html.replace(/Casa Viva/g, comercio(o).nombre);
		return html;
	}
	function patchInicio(html, m) {
		var extra = multiPills(m);
		if (extra) { html = html.replace('<div class="bici-pills">', extra + '<div class="bici-pills">'); }
		if (html.indexOf('href="#radar"') === -1) {
			html = html.replace('<a href="#ajustes">Mis zonas</a>', '<a href="#radar">Radar</a><a href="#ajustes">Mis zonas</a>');
		}
		return html;
	}
	function patchVivo(html, m) {
		var extra = multiPills(m);
		if (extra) { html = html.replace('<section class="bici-panel">', extra + '<section class="bici-panel">'); }
		if (html.indexOf('Desliza para entregar') !== -1 && html.indexOf('Foto de entrega') === -1) {
			html = html.replace('Desliza para entregar</b></div>', 'Desliza para entregar</b></div><label class="bx-ghost">Foto de entrega (opcional)<input id="v2-foto" type="file" accept="image/*" hidden></label>');
		}
		var c = m.carrera || {};
		html = html.replace(/Casa Viva/g, comercio(c).nombre);
		return html;
	}
	function patchDinero(html, m) {
		var grupos = {};
		((m.carreras || []).concat([])).forEach(function (c) {
			if (!(c.stage === 'delivered' && (c.needsDeposit || (c.money && c.money.bring && c.money.bring !== 'Nada')))) { return; }
			var n = comercio(c).nombre;
			grupos[n] = (grupos[n] || 0) + 1;
		});
		var names = Object.keys(grupos);
		if (names.length > 1) {
			var extra = names.map(function (n) { return '<div class="bx-line"><span>Para ' + esc(n) + '</span><b>efectivo de esa tienda</b></div>'; }).join('');
			html = html.replace('<div class="bici-links">', extra + '<div class="bici-links">');
		}
		return html;
	}

	function elegir(m) {
		m = m || {};
		applyNoche();
		if (m.blocked && (m.blocked.code === 'palla_not_messenger' || m.blocked.code === 'palla_pending')) { return pantallaRevision(m); }
		if (m.blocked && (m.blocked.code === 'palla_nolink' || m.blocked.code === 'palla_token') && m.entrarPaso !== 'codigo' && m.view !== 'entrar-email' && m.view !== 'crear-cuenta') { return pantallaEntrar(m); }
		if (!m.permisosOk && !m.practica && m.hoy) { return pantallaCheck(m); }
		var v = m.view || 'carreras';
		if (m.pending && (v === 'carreras' || v === 'anotado')) { return pantallaAnotado(m); }
		if (v === 'vehiculo') { return pantallaVehiculo(m); }
		if (v === 'mantenimiento') { return pantallaMant(m); }
		if (v === 'libreta') { return pantallaLibreta(m); }
		if (v === 'radar') { return pantallaRadar(m); }
		if (v === 'garmin') { return pantallaGarmin(m); }
		if (v === 'pedido') { return pantallaVale(m); }
		if (v === 'vale-qr') { return pantallaValeQr(m); }
		if (v === 'algo') { return pantallaAlgo(m); }
		if (v === 'pasar') { return pantallaPasar(m); }
		if (v === 'cobrar') { return pantallaCobro(m); }
		if (v === 'hecho' && m.carrera && (m.carrera.needsDeposit || (m.carrera.money && m.carrera.money.bring && m.carrera.money.bring !== 'Nada' && !m.carrera.money.prepaid))) { return pantallaCobro(m); }
		if (v === 'parte') { return pantallaParte(m); }
		if (v === 'ayuda') { return pantallaAyuda(m); }
		if (v === 'ajustes') { return pantallaZonas(m); }
		if (v === 'checklist') { return pantallaCheck(m); }
		if (v === 'tarifas') { return pantallaTarifasV2(m); }
		if (v === 'revision') { return pantallaRevision(m); }
		if (m.offline && m.carreras && m.carreras.length && (v === 'carreras' || v === 'carrera') && !m.verInicio) { return pantallaOffline(m); }
		return '';
	}

	function wrap() {
		if (!w.PallaUI || w.PallaUI._v2) { return; }
		var orig = w.PallaUI.pintar;
		w.PallaUI._pintarOrig = orig;
		w.PallaUI.pintar = function (m) {
			var html = elegir(m);
			if (!html) {
				html = orig(m);
				if (m && m.offers && m.offers.length && (m.view === 'carreras' || !m.view) && !m.verInicio) { html = patchOferta(html, m); }
				if (m && (m.view === 'carreras' || !m.view) && html.indexOf('bici-home') !== -1) { html = patchInicio(html, m); }
				if (html.indexOf('bici-vivo') !== -1) { html = patchVivo(html, m); }
				if (m && m.view === 'dinero') { html = patchDinero(html, m); }
				if (m && m.view === 'tarifas') {
					html = html.replace('<div class="cvx-buscar">', '<div class="cvx-buscar">');
					html = html.replace('placeholder=', 'placeholder=');
				}
				if (m && m.offline && html.indexOf('bx-off') === -1) {
					html = html.replace('<div class="cvx">', '<div class="cvx"><div class="bx-off" role="status">' + ico('wifi') + '<span>Sin señal · Quedó guardado y se envía al volver</span></div>');
				}
			}
			applyNoche();
			if (document.body && document.body.classList) {
				document.body.classList.toggle('bici-vale-page', !!(m && m.view === 'pedido'));
				document.body.classList.toggle('bici-vale-qr-page', !!(m && m.view === 'vale-qr'));
			}
			if (!(m && (m.view === 'pedido' || m.view === 'vale-qr'))) { fotoCerrar(); }
			if (typeof w.requestAnimationFrame === 'function') { w.requestAnimationFrame(paintQr); }
			else { setTimeout(paintQr, 0); }
			return html;
		};
		w.PallaUI._v2 = true;
	}
	wrap();

	function val(id) { var el = document.getElementById(id); return el ? el.value : ''; }
	document.addEventListener('click', function (e) {
		var el = e.target.closest && e.target.closest('[data-act]');
		if (!el) { return; }
		var a = el.getAttribute('data-act');
		if (a === 'vale-foto') { fotoAbrir(el.getAttribute('data-src'), el.getAttribute('data-cap')); return; }
		if (a === 'vale-foto-cerrar') { fotoCerrar(); return; }
		if (a === 'v2-veh') { var d = data(); d.veh.tipo = el.getAttribute('data-v'); save(d); location.hash = '#vehiculo'; w.dispatchEvent(new Event('palla:repaint')); return; }
		if (a === 'v2-veh-guardar') {
			var d2 = data(), v = d2.veh;
			v.peso = parseFloat(val('v2-peso')) || v.peso;
			v.altura = parseFloat(val('v2-altura')) || v.altura;
			v.autonomia = parseFloat(val('v2-auto')) || v.autonomia;
			v.bateria = val('v2-bat') || v.bateria;
			v.renta = parseFloat(val('v2-renta')) || v.renta;
			v.pcup = parseFloat(val('v2-pcup')) || v.pcup;
			v.pusd = parseFloat(val('v2-pusd')) || v.pusd;
			v.kml = parseFloat(val('v2-kml')) || v.kml;
			v.aceite = parseFloat(val('v2-aceite')) || v.aceite;
			save(d2);
			location.hash = '#carreras';
			return;
		}
		if (a === 'v2-full') { var d3 = data(); d3.cargaAl = Date.now(); save(d3); return; }
		if (a === 'v2-gasto') {
			var cup = parseFloat(prompt('¿Cuánto gastaste? (CUP)', '') || '0');
			if (cup > 0) { var d4 = data(); d4.gastos.push({ dia: hoyKey(), cup: cup }); save(d4); w.dispatchEvent(new Event('palla:repaint')); }
			return;
		}
		if (a === 'v2-meta') { var d5 = data(); d5.meta = parseInt(val('v2-meta'), 10) || d5.meta; save(d5); w.dispatchEvent(new Event('palla:repaint')); return; }
		if (a === 'v2-afuera') {
			var n = parseFloat(prompt('¿Cuánto cobraste por esa carrera? (CUP)', '') || '0');
			if (n > 0) { var d6 = data(); d6.libreta.push({ dia: hoyKey(), cup: n, nota: 'Carrera particular' }); save(d6); w.dispatchEvent(new Event('palla:repaint')); }
			return;
		}
		if (a === 'v2-radar') { var d7 = data(); d7.radarChip = el.getAttribute('data-v'); save(d7); w.dispatchEvent(new Event('palla:repaint')); return; }
		if (a === 'v2-pin') {
			var tipo = (data().radarChip === 'carga') ? 'carga' : 'ponchera';
			var d8 = data(); d8.radar.push({ tipo: tipo, at: Date.now() }); save(d8); w.dispatchEvent(new Event('palla:repaint')); return;
		}
		if (a === 'v2-espera') {
			var id = el.getAttribute('data-id');
			var d9 = data(); d9.espera[id] = Date.now() + 10 * 60 * 1000; save(d9);
			w.dispatchEvent(new Event('palla:repaint'));
			return;
		}
		if (a === 'v2-dir') { location.hash = '#pedido/' + el.getAttribute('data-id'); return; }
		if (a === 'v2-noche') { var d10 = data(); d10.nocheManual = nocheOn() ? 'off' : 'on'; save(d10); applyNoche(); w.dispatchEvent(new Event('palla:repaint')); return; }
		if (a === 'v2-strava') { alert('La conexión con Strava todavía no está activa.'); return; }
		if (a === 'v2-pagar') { location.hash = '#cuenta'; return; }
	}, true);
	document.addEventListener('change', function (e) {
		if (e.target && e.target.id === 'v2-foto' && e.target.files && e.target.files[0]) {
			var id = (location.hash.split('/')[1] || '');
			var d = data(); d.fotos[id] = e.target.files[0].name; save(d);
		}
	});
	document.addEventListener('keydown', function (e) {
		if ((e.key === 'Escape' || e.key === 'Esc') && fotoNodo()) { fotoCerrar(); }
	});
	w.addEventListener('hashchange', function () { fotoCerrar(); });
	w.PallaExtra = { data: data, comercio: comercio, nocheOn: nocheOn, valeItems: valeItems, qrTexto: qrTexto, paintQr: paintQr, cifraVale: cifraVale, captionItem: captionItem };
	if (w.MutationObserver) {
		var qrObs = new w.MutationObserver(function () { paintQr(); });
		var startQrObs = function () {
			var app = document.getElementById('app');
			if (app) { qrObs.observe(app, { childList: true, subtree: true }); paintQr(); }
		};
		if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', startQrObs); }
		else { startQrObs(); }
	}
	setInterval(function () {
		if (document.querySelector('.bx-ring') || document.querySelector('.bx-badge')) { w.dispatchEvent(new Event('palla:repaint')); }
	}, 1000);
})(window);
