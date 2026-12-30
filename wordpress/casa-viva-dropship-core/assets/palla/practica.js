/* Pa'llá 3.14.64.1 · MODO PRÁCTICA (/palla/?practica=1). Nada es real: ni pedidos, ni dinero, ni mensajes.
 * Un «servidor» de mentira con las MISMAS reglas que Core (CVD_Tarjeta_Carrera::stage/allowed/submit,
 * CVD_Bot_Bridge::claim_by_messenger, CVD_Palla_Api) para entrenar a mensajeros y probar la app sin tocar pedidos.
 * La barra de arriba simula lo que pasa fuera: perder la señal, otro mensajero que coge, la tienda que cancela o quita
 * la carrera, la dependienta que marca «Dinero recibido». Se guarda en este teléfono (localStorage palla.p.*). */
(function () {
	'use strict';
	var KEY = 'palla.p.mundo';
	var PROBLEMS = { no_estaba: 'El cliente no estaba', parte: 'Solo quiso una parte', devuelve: 'Lo devuelve', vale_mal: 'El vale está mal', otro: 'Otro problema' };
	var STORE = 'Casa Viva · Conill A esq. 45 #864';

	/* sinp2-1612: las mensajerías de la práctica salen de la tabla EN VIVO (window.PALLA.tarifas, la misma de Tarifas).
	 * Los números fijos de abajo son solo respaldo si la tabla no llega, y son los valores del 16-dic-2026 (tras la subida). */
	function norm(x) { return String(x || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); }
	var TARIFA_ZONAS = {
		'Siboney, Playa': ['Playa', 'Siboney', 2800],
		'El Vedado, Plaza': ['Plaza de la Revolucion', 'El Vedado', 2000],
		'Vedado': ['Plaza de la Revolucion', 'El Vedado', 2000],
		'Lawton, 10 de Octubre': ['Diez de Octubre', 'Lawton', 2500],
		'Lawton': ['Diez de Octubre', 'Lawton', 2500],
		'Alamar, Habana del Este': ['Habana del Este', 'Alamar', 4250],
		'Cerro': ['Cerro', '', 2200],
		'Centro Habana': ['Centro Habana', '', 2100],
		'Playa': ['Playa', 'Playa', 2300]
	};
	function tarifa(zone) {
		var d = TARIFA_ZONAS[zone];
		if (!d) { return null; }
		var T = (window.PALLA && window.PALLA.tarifas) || [];
		for (var i = 0; i < T.length; i++) {
			var r = T[i];
			if (r && !r.c && r.fee > 0 && norm(r.m) === norm(d[0]) && (d[1] === '' ? (norm(r.z) === '' || norm(r.z) === norm(d[0])) : norm(r.z) === norm(d[1]))) { return r.fee; }
		}
		return d[2];
	}
	function alDia() { // también para lo guardado en el teléfono antes de una subida de tarifas
		if (!W || !W.orders) { return; }
		W.orders.forEach(function (o) { var f = tarifa(o.zone); if (f && o.fee !== f) { o.fee = f; } });
		var demo = find(9003);
		if (demo) { demo.fee = 2500; } // carrera de la maqueta aprobada: Para ti 2.250 CUP
	}

	function money(a, cur) {
		var dec = cur === 'CUP' || Math.abs(a - Math.round(a)) < 0.005 ? 0 : 2;
		var p = (+a).toFixed(dec).split('.');
		return p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (dec ? ',' + p[1] : '') + ' ' + cur;
	}
	function moneyText(by) { var o = []; ['USD', 'CUP', 'EUR'].forEach(function (c) { if (by && by[c] > 0) { o.push(money(by[c], c)); } }); return o.join(' + '); }
	function add(a, b) { var o = {}; [a, b].forEach(function (x) { Object.keys(x || {}).forEach(function (k) { o[k] = Math.round(((o[k] || 0) + (+x[k] || 0)) * 100) / 100; }); }); return o; }
	function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; }
	function hour() { return new Date().getHours(); }
	function deadline(h) { return h >= 16 ? 'mañana antes de las 4:00 p. m. (ya pasaron las 4:00 p. m.)' : 'antes de las 4:00 p. m.'; }

	// Pagos como CVD_Cuban_Checkout (kind, currency, amount, prepaid). amount null = CUP sin tasa (el mensajero escribe la cifra).
	var PAY = {
		cash_usd: { label: 'Efectivo USD', currency: 'USD' },
		cash_cup: { label: 'Efectivo CUP', currency: 'CUP' },
		transfer_cup: { label: 'Transferencia CUP', currency: 'CUP', transfer: true },
		zelle: { label: 'Zelle', currency: 'USD', prepaid: true }
	};
	function fresh() {
		var o = function (id, when, zone, items, fee, kind, amount, change, cust) {
			return { id: id, when: when, zone: zone, items: items, fee: fee, kind: kind, amount: amount, change: change || {}, cust: cust, owner: 0, stage: 'offered', at: '', collected: null, transfer: false, received: false, incident: '' };
		};
		return {
			v: 2, online: true, me: 1, log: [], cids: {},
			orders: [
				o(9003, 'hoy · lo antes posible', 'Vedado', ['1× Pedido de práctica'], 2500, 'zelle', 20, {}, { name: 'Ana María', address: 'Calle 23 #412, apto 4', ref: '', phone: '5350000003' }),
				o(9001, 'hoy · por la tarde', 'Siboney, Playa', ['4× Cojín decorativo — 11 USD c/u = 44 USD'], 2800, 'cash_usd', 44, {}, { name: 'Dasiel (práctica)', address: 'Calle 15 e/ 180 y 182', ref: 'frente a la escuela', phone: '5350000001' }),
				o(9002, 'hoy · lo antes posible', 'El Vedado, Plaza', ['1× Juego de sábanas — 25 USD', '2× Funda de almohada — 5 USD c/u = 10 USD'], 2000, 'cash_cup', 12250, { USD: 10 }, { name: 'Mairelis (práctica)', address: 'Calle 23 #1054 e/ 12 y 14', ref: 'edificio azul, 3er piso', phone: '5350000002' }),
				o(9004, 'hoy · por la tarde', 'Alamar, Habana del Este', ['1× Cortina blackout — 18 USD'], 4250, 'transfer_cup', null, {}, { name: 'Osmany (práctica)', address: 'Zona 9, edificio 42, apto 6', ref: 'cerca del policlínico', phone: '5350000004' }),
				o(9007, 'hoy · lo antes posible', 'Playa', ['1× Ventilador recargable — 26 USD'], 2200, 'cash_usd', 26, {}, { name: 'Luis (práctica)', address: 'Calle 3 #120', ref: 'portón verde', phone: '5350000007' })
			]
		};
	}
	var W;
	function load() { try { W = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { W = null; } if (!W || W.v !== 2) { W = fresh(); W.v = 2; save(); } alDia(); }
	function save() { try { localStorage.setItem(KEY, JSON.stringify(W)); } catch (e) {} }
	function find(id) { for (var i = 0; i < W.orders.length; i++) { if (String(W.orders[i].id) === String(id)) { return W.orders[i]; } } return null; }

	// ----- Reglas de Core -----
	function stage(o) { // CVD_Tarjeta_Carrera::stage para el mensajero de la práctica
		if (o.stage === 'cancelled') { return 'cancelled'; }
		if (o.owner !== W.me) { return 'other'; }
		if (o.incident) { return 'incident'; }
		return { assigned: 'pickup', picked: 'route', delivered: 'delivered' }[o.stage] || 'other';
	}
	function allowed(st, action) { return ({ recogi: ['pickup'], entregado: ['pickup', 'route'], problema: ['pickup', 'route', 'delivered'], suelto: ['pickup'] }[action] || []).indexOf(st) !== -1; }
	function defaults(o) { // CVD_Messenger_Delivered_Link::default_amounts
		var p = PAY[o.kind];
		if (p.prepaid) { return { usd: 0, cup: 0, eur: 0, method: 'transfer', prepaid: true, known: true }; }
		var a = { usd: 0, cup: 0, eur: 0, method: p.transfer ? 'transfer' : '', prepaid: false, known: true };
		var raw = o.amount;
		var knownAmt = raw !== null && raw !== undefined && raw !== '' && isFinite(+raw);
		if (p.currency === 'CUP') { a.cup = knownAmt ? +raw : 0; } else { a.usd = knownAmt ? +raw : 0; }
		a.known = knownAmt || p.currency !== 'CUP' || +raw === 0;
		if (!knownAmt && p.currency === 'CUP') { a.known = false; }
		return a;
	}
	function productsOf(o) { var a = defaults(o); var by = {}; if (a.usd) { by.USD = a.usd; } if (a.cup) { by.CUP = a.cup; } return by; }
	function moneyBefore(o) {
		var p = PAY[o.kind], a = defaults(o), products = productsOf(o);
		var unknown = !a.prepaid && !a.known;
		var zero = !a.prepaid && a.known && !moneyText(products);
		var transfer = !a.prepaid && a.method === 'transfer';
		var bring = add(a.prepaid || transfer ? {} : products, o.change);
		var pt = moneyText(products), bt = moneyText(bring);
		var feeTxt = money(o.fee, 'CUP');
		var charge = a.prepaid ? 'Nada de productos: ya pagó por ' + p.label + '.' : unknown ? p.label + ' · 18 USD en CUP a la tasa del día — pregunta la tasa en la tienda.' : zero ? (o.fee > 0 ? 'Producto pagado ($0). Cobrar solo mensajería · ' + feeTxt : 'Ya pagado ($0). Sin cobro en puerta.') : pt + (transfer ? ' por transferencia a la tarjeta de Casa Viva (pide la captura)' : ' en efectivo');
		var short = a.prepaid ? 'Nada' : unknown ? 'Pregunta' : zero ? (o.fee > 0 ? 'Solo mensajería: ' + feeTxt : 'Sin cobro en puerta') : pt;
		if (unknown) { bt = 'Lo que cobres' + (moneyText(o.change) ? ' + ' + moneyText(o.change) + ' del vuelto' : ''); }
		return {
			after: false, prepaid: a.prepaid, unknown: unknown, zero: zero, transfer: transfer, kind: o.kind, label: p.label, currency: p.currency,
			products: products.USD || products.CUP ? products : { USD: 0 }, productsText: pt, productUsd: knownProduct(o), amountDue: unknown ? null : (a.prepaid || zero ? 0 : (a.usd || a.cup || 0)),
			change: o.change, changeText: moneyText(o.change), payWith: o.change.USD ? '50 USD' : '',
			charge: charge, chargeShort: short, bring: bt || 'Nada',
			bringDetail: moneyText(o.change) && !unknown ? (!transfer && !a.prepaid ? pt + ' de productos + ' : '') + moneyText(o.change) + ' del vuelto que te dio la tienda' : '',
			deadline: bt ? 'Antes de las 4:00 p. m.' : 'La mensajería es tuya.', fee: o.fee, feeText: feeTxt
		};
	}
	function knownProduct(o) { return (o.amount === null || o.amount === undefined || o.amount === '') ? null : +o.amount; }
	function bringAfter(o) { return add(o.transfer || defaults(o).prepaid ? {} : o.collected || {}, o.change); }
	function sentence(o) {
		var b = moneyText(bringAfter(o));
		if (!b) { return defaults(o).prepaid ? 'Los productos ya estaban pagados: no llevas dinero de productos a la tienda.' : 'No llevas dinero de productos a la tienda.'; }
		var detail = moneyText(o.change) ? ' (' + (moneyText(o.transfer ? {} : o.collected) ? moneyText(o.collected) + ' de productos + ' : '') + moneyText(o.change) + ' del vuelto que te dio la tienda)' : '';
		var d = deadline(o.atHour || hour());
		return 'Lleva ' + b + ' a la tienda' + detail + ' ' + d + (d.slice(-1) === '.' ? '' : '.');
	}
	// seguimiento-vivo-1712: puntos de práctica (aproximados, por barrio) para el mapa en vivo.
	var GEO = { 'Siboney, Playa': [23.0905, -82.4612], 'El Vedado, Plaza': [23.1352, -82.3893], 'Lawton, 10 de Octubre': [23.0948, -82.3566], 'Alamar, Habana del Este': [23.1622, -82.2785], 'Cerro': [23.1093, -82.3787], 'Centro Habana': [23.1378, -82.3702] };
	function geo(o) { return GEO[o.zone] || null; }
	var FOTO_COJIN = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 56 56"><rect width="56" height="56" rx="10" fill="#E8D7B8"/><rect x="10" y="14" width="36" height="28" rx="8" fill="#C9B08A"/><rect x="14" y="18" width="28" height="20" rx="6" fill="#F3E6C4"/></svg>');
	var FOTO_VENT = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 56 56"><rect width="56" height="56" rx="10" fill="#E4E0D6"/><circle cx="28" cy="26" r="12" fill="none" stroke="#1A1714" stroke-width="2"/><path d="M28 14v24M16 26h24" stroke="#1A1714" stroke-width="2"/><rect x="22" y="40" width="12" height="6" rx="2" fill="#1A1714"/></svg>');
	var PRACTICA_ITEMS = {
		9001: [{ name: 'Cojín decorativo', variation: 'Beige · 45×45 cm', quantity: 4, unit_price: 11, line_total: 44, image_url: FOTO_COJIN }],
		9002: [{ name: 'Juego de sábanas', variation: 'Blanco · Queen', quantity: 1, unit_price: 25, line_total: 25, image_url: '' }, { name: 'Funda de almohada', variation: 'Blanco', quantity: 2, unit_price: 5, line_total: 10, image_url: '' }],
		9003: [{ name: 'Pedido de práctica', variation: '', quantity: 1, unit_price: 20, line_total: 20, image_url: '' }],
		9007: [{ name: 'Ventilador recargable', variation: 'Blanco', quantity: 1, unit_price: 26, line_total: 26, image_url: FOTO_VENT }]
	};
	function structuredOf(o) {
		if (o.structured_items && o.structured_items.length) { return o.structured_items; }
		if (PRACTICA_ITEMS[o.id]) { return PRACTICA_ITEMS[o.id]; }
		return (o.items || []).map(function (line) {
			var m = /^(\d+)×\s+(.+?)(?:\s+—\s+([\d.,]+)\s*USD(?:\s+c\/u\s+=\s+([\d.,]+)\s*USD)?)?$/.exec(String(line || ''));
			if (!m) { return { name: String(line || 'Artículo'), variation: '', quantity: 1, unit_price: 0, line_total: 0, image_url: '' }; }
			var q = +m[1] || 1, unit = parseFloat(String(m[3] || '0').replace(',', '.')) || 0, total = m[4] ? (parseFloat(String(m[4]).replace(',', '.')) || unit * q) : unit;
			return { name: m[2], variation: '', quantity: q, unit_price: q > 1 && !m[4] ? unit : (q > 1 ? unit : unit), line_total: q > 1 ? (m[4] ? total : unit * q) : unit, image_url: '' };
		});
	}
	function card(o) {
		var st = stage(o);
		var structured = structuredOf(o);
		return {
			id: o.id, number: String(o.id), stage: st, test: false, when: o.when, eta: o.eta || '', arrived: o.arrived || '', enTienda: o.enTienda || '', dest: geo(o), pase: o.pase && o.pase.from === W.me ? { to: o.pase.to, toName: compaName(o.pase.to), at: o.pase.at || '' } : null,
			customer: { name: o.cust.name, first: o.cust.name.split(' ')[0], address: o.cust.address, zone: o.zone, reference: o.cust.ref, note: '', phone: o.cust.phone, phoneLabel: '+53 ' + o.cust.phone.slice(2, 6) + ' ' + o.cust.phone.slice(6), alt: '', altLabel: '' },
			map: 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(o.cust.address + ', ' + o.zone + ', La Habana'), items: o.items, structured_items: structured, qr_url: o.qr_url || ('CV-PEDIDO-' + o.id), mensajero_nombre: 'Mensajero de práctica', foto: (structured[0] && structured[0].image_url) || '', pickup: { place: STORE, zone: 'Nuevo Vedado', hours: 'de 10:00 a. m. a 5:00 p. m.', suppliers: [] }, assembly: '',
			money: (function () { var base = st === 'delivered' ? { after: true, prepaid: defaults(o).prepaid, bring: moneyText(bringAfter(o)) || 'Nada', sentence: sentence(o), deadline: deadline(o.atHour || hour()), fee: o.fee, feeText: money(o.fee, 'CUP') } : moneyBefore(o); var cut = o.fee > 0 ? Math.min(o.fee, Math.min(500, Math.round((o.fee * 0.10) / 10) * 10)) : 0; base.pallaCut = cut; base.gana = Math.max(0, o.fee - cut); return base; })(),
			needsDeposit: st === 'delivered' && !!moneyText(bringAfter(o)) && !o.received,
			depositAmountText: moneyText(bringAfter(o)) || '',
			comercio_id: o.comercio_id || 'casa-viva', comercio_nombre: o.comercio_nombre || 'Casa Viva', comercio_direccion: o.comercio_direccion || 'Conill A esq. 45 #864', comercio_whatsapp: '5354056173', hora_cierre_efectivo: '4:00 p. m.', tipo_envio: 'mensajeria', vehiculo_apto: ''
		};
	}
	function offer(o) {
		var a = defaults(o);
		var cut = o.fee > 0 ? Math.min(o.fee, Math.min(500, Math.round((o.fee * 0.10) / 10) * 10)) : 0; // 3.14.204: 10% redondeado a 10 CUP, tope 500
		var collect = a.prepaid ? 'Nada, ya pagó' : (!a.known ? 'Lo que diga la tienda' : (moneyText(productsOf(o)) || (o.fee > 0 ? 'Solo mensajería · ' + money(o.fee, 'CUP') : 'Ya pagado ($0)')));
		return { id: o.id, number: String(o.id), when: o.when, zone: o.zone, from: (o.comercio_nombre || 'Casa Viva') + ' · Nuevo Vedado', items: o.items, fee: o.fee, feeText: money(o.fee, 'CUP'), pallaCut: cut, gana: Math.max(0, o.fee - cut), collect: collect, change: moneyText(o.change), assembly: '', supplier: false, dest: geo(o), comercio_id: o.comercio_id || 'casa-viva', comercio_nombre: o.comercio_nombre || 'Casa Viva', comercio_direccion: o.comercio_direccion || 'Conill A esq. 45 #864', comercio_whatsapp: '5354056173', hora_cierre_efectivo: '4:00 p. m.', tipo_envio: 'mensajeria', vehiculo_apto: '' };
	}
	// 3.14.83: en la práctica, el botón Disponible y sus ajustes se guardan solo en memoria.
	var DISP = { on: true, legacy: true, zonas: [], solo: false, hasta: '' };
	var ZONAS = ['Playa', 'Plaza de la Revolución', 'Centro Habana', 'La Habana Vieja', 'Cerro', 'Diez de Octubre', 'Arroyo Naranjo', 'Boyeros', 'Marianao', 'La Lisa', 'Regla', 'Guanabacoa', 'San Miguel del Padrón', 'La Habana del Este', 'Cotorro'];
	function dispView() { return { on: DISP.on, legacy: DISP.legacy, zonas: DISP.zonas.slice(), solo: DISP.solo, hasta: DISP.hasta, until: 0, untilText: DISP.on && DISP.hasta ? DISP.hasta : '', todas: ZONAS }; }
	function disponible(b) {
		if (b.on !== undefined) { DISP.on = !!b.on; }
		if (b.zonas) { DISP.zonas = b.zonas.filter(function (z) { return ZONAS.indexOf(z) !== -1; }); }
		if (b.solo !== undefined) { DISP.solo = !!b.solo; }
		if (b.hasta !== undefined) { DISP.hasta = /^\d\d:\d\d$/.test(b.hasta) ? b.hasta : ''; }
		DISP.legacy = false;
		return dispView();
	}
	function parteEjemplo() {
		var k = (/[?&]parte=(ejemplo|aviso|tope)(?:&|$)/.exec(location.search) || [])[1];
		if (!k) { return null; }
		var e = { ejemplo: [1250, 250], aviso: [2250, 0], tope: [3750, 0] }[k];
		var f = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' CUP'; };
		return { linea: 'Parte de Pa\'llá: ' + f(e[0]) + ' · Pagado: ' + f(e[1]), pendiente: e[0], tope: 3500, avisoN: 2000, aviso: k === 'aviso' ? 'Puedes ir pagando cuando quieras.' : '', pausado: k === 'tope', pausaTexto: k === 'tope' ? 'Ponte al día con la Parte de Pa\'llá para seguir cogiendo carreras.' : '', formas: k === 'tope' ? 'En la tienda, por transferencia o dejándolo en cada mensajería.' : '' };
	}
	function hoy() {
		var rows = [], earned = 0, pending = {};
		W.orders.forEach(function (o) {
			if (o.owner !== W.me || o.stage !== 'delivered') { return; }
			var b = bringAfter(o), owes = !!moneyText(b) && !o.received;
			var cut = o.fee > 0 ? Math.min(o.fee, Math.min(500, Math.round((o.fee * 0.10) / 10) * 10)) : 0;
			var gana = Math.max(0, o.fee - cut);
			earned += gana; if (owes) { pending = add(pending, b); }
			rows.push({ id: o.id, number: String(o.id), zone: o.zone.split(',')[0], feeText: money(gana, 'CUP'), cash: moneyText(b) || 'Nada que llevar', pending: owes });
		});
		var d = new Date(), days = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'], months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
		return {
			ok: true, now: d.toISOString(), practica: true, tester: true,
			yo: { id: W.me, name: 'Mensajero de práctica', first: (window.PALLA_PRACTICA_NOMBRE || 'tú'), vehicle: 'Moto', vehiculo: (/[?&]veh=([a-z-]+)/.exec(location.search) || [])[1] || 'moto', available: true }, // iconos-1712
			ofertas: W.orders.filter(function (o) { return o.stage === 'offered' && !o.owner; }).map(offer),
			pases: pasesParaMi(), companeros: COMPAS,
			disp: dispView(), // 3.14.83: 🟢 Disponible / ⚪ No disponible
			carreras: W.orders.filter(function (o) { return ['pickup', 'route', 'incident'].indexOf(stage(o)) !== -1 || (o.stage === 'delivered' && !!moneyText(bringAfter(o)) && !o.received); }).map(card),
			parteApp: parteEjemplo(), // parte-app-1612: solo con ?practica=1&parte=ejemplo|aviso|tope (capturas); si no, nada
			dinero: { label: days[d.getDay()] + ' ' + d.getDate() + ' ' + months[d.getMonth()] + ' · ' + rows.length + (rows.length === 1 ? ' carrera entregada' : ' carreras entregadas'), delivered: rows.length, earned: earned, earnedText: String(earned).replace(/\B(?=(\d{3})+(?!\d))/g, '.'), pending: pending, pendingText: moneyText(pending), deadline: deadline(hour()), rows: rows }
		};
	}
	// mi-cuenta-1712: «Mi cuenta» de la práctica (de ejemplo, nada es real).
	function cuentaPractica() {
		var f = function (n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
		var car = [['Caballo Blanco', '17 dic', 4250, 350], ['Almendares', '17 dic', 2100, 250], ['Siboney', '16 dic', 2800, 250], ['Guanabacoa', '16 dic', 3750, 350]];
		return { ok: true, pendiente: 700, pendienteText: '700 CUP', acumulado: 1200, pagado: 500, tope: 3500, aviso: 2000, pausado: false,
			carreras: car.map(function (r) { return { zona: r[0], fecha: r[1], tarifa: f(r[2]) + ' CUP', parte: f(r[3]) }; }),
			pagos: [{ metodo: 'En la tienda', fecha: '16 dic', importe: '−500 CUP' }] };
	}
	// 3.14.69.16: historial de práctica = lo entregado hoy en la práctica + dos días de ejemplo.
	function historial() {
		var today = hoy().dinero, fee = function (n) { return money(n, 'CUP'); };
		var past = [
			{ label: 'Ayer', count: 3, earnedText: '', rows: [{ id: 1, number: '8001', zone: 'Vedado', fee: tarifa('Vedado'), cash: '25 USD', pending: false }, { id: 2, number: '8002', zone: 'Siboney', fee: tarifa('Siboney, Playa'), cash: '44 USD', pending: false }, { id: 3, number: '8003', zone: 'Cerro', fee: tarifa('Cerro'), cash: '', pending: false }] },
			{ label: 'Hace 2 días', count: 1, earnedText: '', rows: [{ id: 4, number: '7990', zone: 'Lawton', fee: tarifa('Lawton'), cash: '20 USD', pending: false }] }
		];
		past.forEach(function (d) { var t = 0; d.rows.forEach(function (x) { t += x.fee; x.feeText = fee(x.fee); }); d.earnedText = fee(t); d.total = t; });
		var extra = (past[0].total + past[1].total) - 7500; // los ejemplos de semana y mes sumaban los días de antes con las tarifas viejas (5.500 + 2.000)
		var days = (today.rows.length ? [{ label: 'Hoy', count: today.rows.length, earnedText: fee(today.earned), rows: today.rows }] : []).concat(past);
		return { ok: true, days: days, hoy: { count: today.rows.length, earnedText: fee(today.earned) }, semana: { count: today.rows.length + 4, earnedText: fee(today.earned + 8300 + extra) }, mes: { count: today.rows.length + 21, earnedText: fee(today.earned + 41200 + extra) } };
	}
	var MSG = {
		won: function (n) { return '✅ #' + n + ' es tuya. Ve a recogerla a la tienda.'; },
		yours: function (n) { return '#' + n + ' ya era tuya.'; },
		taken: function (n) { return '#' + n + ' ya la cogió otro.'; },
		picked: function (n) { return '✅ #' + n + ': anotado, ya tienes el paquete. Ahora llévalo al cliente.'; },
		already_picked: function (n) { return '#' + n + ': ya constaba que tienes el paquete.'; },
		delivered: function (n) { return '✅ ¡#' + n + ' entregado! La mensajería es tuya.'; },
		already: function (n) { return '#' + n + ' ya constaba como entregado.'; },
		cash_deposited: function (n) { return '#' + n + ': efectivo entregado en tienda.'; },
		needs_amount: function (n) { return '#' + n + ': escribe cuánto cobraste de los productos (USD o CUP).'; },
		problem: function (n) { return '⚠️ #' + n + ': avisado. La tienda ya lo sabe y te llama o te escribe. No lo marques entregado hasta que te digan.'; },
		problem_already: function (n) { return '#' + n + ': ya había un problema avisado. La tienda lo está viendo.'; },
		problem_empty: function () { return 'Elige qué pasó (y si es «Otro problema», escríbelo en una frase).'; },
		released: function (n) { return 'Soltaste #' + n + '. Vuelve a estar libre para otro mensajero. ¡Gracias por avisar!'; },
		too_late: function (n) { return '#' + n + ': ya tienes el paquete, no se puede soltar. Si no puedes entregarlo, toca «Problema».'; },
		not_now: function (n) { return '#' + n + ': eso ya no se puede en este paso del pedido.'; },
		not_found: function () { return 'No encuentro ese pedido.'; }
	};
	function note(t) { W.log.push(new Date().toTimeString().slice(0, 5) + ' ' + t); W.log = W.log.slice(-40); }

	function claim(b) {
		var o = find(b.order), n = String(b.order);
		if (!o) { return { result: 'not_found', message: MSG.not_found() }; }
		if (o.owner === W.me && o.stage !== 'offered') { return { result: 'yours', number: n, message: MSG.yours(n), carrera: card(o) }; }
		if (o.owner || o.stage !== 'offered') { return { result: 'taken', number: n, message: MSG.taken(n) }; }
		o.owner = W.me; o.stage = 'assigned'; note('Cogiste #' + n + ' (en el grupo saldría «✅ #' + n + ' es tuya» y el vale por privado).');
		return { result: 'won', number: n, message: MSG.won(n), carrera: card(o) };
	}
	function action(b) {
		var o = find(b.order), n = String(b.order), act = b.action;
		if (!o) { return { result: 'not_found', message: MSG.not_found() }; }
		var st = stage(o), code;
		if (act === 'depositar_dinero') {
			o.received = true;
			return { result: 'cash_deposited', action: act, number: n, message: '#' + n + ': efectivo entregado en tienda.', carrera: card(o) };
		}
		// 3.14.71.2: «Llegué» (en camino, una vez): en la de verdad avisa a la gestora.
		if (act === 'en_camino_tienda') { // la pantalla vieja; en v2 el paso 1 es Recogí. No bloquear la práctica.
			if (st !== 'pickup') { return { result: 'not_now', number: n, message: MSG.not_now(n), carrera: card(o) }; }
			o.enTienda = o.enTienda || new Date().toISOString();
			return { result: 'en_camino', action: act, number: n, message: 'En camino a la tienda.', carrera: card(o) };
		}
		if (act === 'en_tienda') { // seguimiento-vivo-1712: «Llegué a la tienda»
			code = st !== 'pickup' ? 'not_now' : (o.enTienda ? 'already_en_tienda' : 'en_tienda');
			if (code === 'en_tienda') { o.enTienda = new Date().toISOString(); note('#' + n + ': Llegué a la tienda.'); }
			return { result: code, action: act, number: n, message: code === 'en_tienda' ? '🏪 #' + n + ': anotado, estás en la tienda.' : '#' + n + ': ' + (code === 'already_en_tienda' ? 'ya constaba que estás en la tienda.' : 'eso ya no se puede en este paso.'), carrera: card(o) };
		}
		if (act === 'llegue') {
			code = st !== 'route' ? 'not_now' : (o.arrived ? 'already_arrived' : 'arrived');
			if (code === 'arrived') { o.arrived = new Date().toISOString(); note('#' + n + ': Llegué (la gestora recibiría «ya está en casa de tu cliente»).'); }
			return { result: code, action: act, number: n, message: code === 'arrived' ? '📍 #' + n + ': avisamos a quien lo vendió de que ya estás allí.' : '#' + n + ': ' + (code === 'already_arrived' ? 'ya constaba que llegaste.' : 'eso ya no se puede en este paso.'), carrera: card(o) };
		}
		if (act === 'entregado' && st === 'delivered') { code = 'already'; }
		else if (act === 'recogi' && st === 'route') { code = 'already_picked'; }
		else if (act === 'problema' && st === 'incident') { code = 'problem_already'; }
		else if (!allowed(st, act)) { code = 'not_now'; }
		else if (act === 'recogi') { o.stage = 'picked'; code = 'picked'; note('#' + n + ': Recogí (la dependienta lo vería en Pedidos).'); }
		else if (act === 'entregado') {
			var a = defaults(o), transfer = a.method === 'transfer';
			if (b.otra && !a.prepaid) { a.usd = num(b.usd); a.cup = num(b.cup); a.eur = num(b.eur); transfer = b.como === 'transferencia'; }
			if (!a.prepaid && a.usd + a.cup + a.eur <= 0) { code = 'needs_amount'; }
			else {
				o.collected = {}; if (a.usd) { o.collected.USD = a.usd; } if (a.cup) { o.collected.CUP = a.cup; } if (a.eur) { o.collected.EUR = a.eur; }
				o.transfer = transfer; o.stage = 'delivered'; o.atHour = hour(); code = 'delivered';
				note('#' + n + ': Entregado (' + (moneyText(o.collected) || 'ya pagado') + (transfer ? ', transferencia' : '') + ').');
			}
		}
		else if (act === 'problema') {
			if (!PROBLEMS[b.motivo] || (b.motivo === 'otro' && String(b.texto || '').trim().length < 3)) { code = 'problem_empty'; }
			else { o.incident = b.motivo; code = 'problem'; note('#' + n + ': Problema «' + PROBLEMS[b.motivo] + '» (la tienda recibiría el aviso).'); }
		}
		else if (act === 'suelto') { o.owner = 0; o.stage = 'offered'; code = 'released'; note('Soltaste #' + n + ' (el bot la vuelve a anunciar en el grupo).'); }
		else if (act === 'depositar_dinero') { o.received = true; code = 'cash_deposited'; note('#' + n + ': efectivo entregado en tienda.'); }
		var out = { result: code, action: act, number: n, message: MSG[code](n) };
		if (code === 'delivered' || code === 'already') { out.message += ' ' + sentence(o); }
		var s2 = stage(o); out.stage = s2;
		if (['pickup', 'route', 'incident', 'delivered'].indexOf(s2) !== -1) { out.carrera = card(o); }
		return out;
	}

	function hora(b) { // CVD_Palla_Api::eta
		var o = find(b.order), n = String(b.order), t = String(b.texto || '').trim().slice(0, 80);
		if (!o) { return { result: 'not_found', message: MSG.not_found() }; }
		if (['pickup', 'route', 'incident'].indexOf(stage(o)) === -1) { return { result: 'not_now', number: n, message: MSG.not_now(n) }; }
		if (t.length < 2) { return { result: 'eta_empty', number: n, message: 'Elige a qué hora lo entregas.' }; }
		o.eta = t; note('#' + n + ': hora «' + t + '» (la gestora o el cliente la recibirían).');
		return { result: 'eta', number: n, message: '🕒 #' + n + ': anotado, lo entregas ' + t + '. Se lo decimos a quien lo espera.', carrera: card(o) };
	}

	var COMPAS = [{ id: 2, name: 'Pedri (práctica)', vehiculo: 'moto' }, { id: 3, name: 'Ana (práctica)', vehiculo: 'bici' }, { id: 4, name: 'Luis (práctica)', vehiculo: 'triciclo' }, { id: 5, name: 'Marta (práctica)', vehiculo: 'taxi-basico' }, { id: 6, name: 'Yoel (práctica)', vehiculo: 'taxi-confort' }]; // iconos-1712
	function compaName(id) { var c = COMPAS.filter(function (x) { return x.id === id; })[0]; return c ? c.name : 'tu compañero'; }
	function pasar(b) { // CVD_Palla_Api::pass_request
		var o = find(b.order), n = String(b.order), to = parseInt(b.to, 10);
		if (!o) { return { result: 'not_found', message: MSG.not_found() }; }
		if (['pickup', 'route'].indexOf(stage(o)) === -1) { return { result: 'not_now', number: n, message: '#' + n + ': ahora no se puede pasar (si hay un problema avisado, la tienda decide).' }; }
		if (!COMPAS.some(function (x) { return x.id === to; })) { return { result: 'bad_to', number: n, message: 'Elige a un compañero que use Pa\'llá.' }; }
		o.pase = { from: W.me, to: to, at: new Date().toISOString().slice(0, 19).replace('T', ' ') }; note('#' + n + ': le pides a ' + compaName(to) + ' que la acepte (el bot le escribiría con su enlace).');
		return { result: 'pass_sent', number: n, message: '🔁 #' + n + ': le pedimos a ' + compaName(to).split(' ')[0] + ' que la acepte. Sigue siendo tuya hasta que diga que sí.', carrera: card(o) };
	}
	function pase(b) { // CVD_Palla_Api::pass_answer
		var o = find(b.order), n = String(b.order), d = b.decision;
		if (!o || !o.pase) { return { result: 'gone', number: n, message: '#' + n + ': ese pase ya no está (la soltó, la entregó o lo canceló).' }; }
		if (d === 'cancelar' && o.pase.from === W.me) { o.pase = null; note('#' + n + ': cancelaste el pase.'); return { result: 'pass_cancelled', number: n, message: '#' + n + ': cancelaste el pase. Sigue siendo tuya.', carrera: card(o) }; }
		if (o.pase.to !== W.me) { return { result: 'gone', number: n, message: '#' + n + ': ese pase ya no está.' }; }
		if (d === 'no') { o.pase = null; note('#' + n + ': no aceptaste el pase.'); return { result: 'pass_declined', number: n, message: 'Listo, no aceptaste #' + n + '. Se lo decimos a tu compañero.' }; }
		if (o.incident) { o.pase = null; return { result: 'not_now', number: n, message: '#' + n + ': ya no se puede pasar.' }; }
		o.owner = W.me; o.eta = ''; o.pase = null; note('#' + n + ': aceptaste el pase (el bot te mandaría el vale y avisaría a la gestora).');
		return { result: 'pass_accepted', number: n, message: '✅ #' + n + ' ahora es tuya. Pon a qué hora la entregas.', carrera: card(o) };
	}
	function pasesParaMi() {
		return W.orders.filter(function (o) { return o.pase && o.pase.to === W.me && o.owner === o.pase.from; }).map(function (o) {
			return { id: o.id, number: String(o.id), from: compaName(o.owner), zone: o.zone, picked: o.stage === 'picked', items: o.items, feeText: money(o.fee, 'CUP'), when: o.when };
		});
	}

	// ----- Lo que pasa fuera de la app (la barra de práctica) -----
	var EVENTS = {
		otro: function (id) { var o = id ? find(id) : W.orders.filter(function (x) { return x.stage === 'offered' && !x.owner; })[0]; if (!o) { return 'No hay carreras libres para que las coja otro.'; } o.owner = 2; o.stage = 'assigned'; note('Otro mensajero cogió #' + o.id + '.'); return 'Otro mensajero cogió #' + o.id + ' (si la tenías en pantalla, verás «ya la cogió otro»).'; },
		cancela: function (id) { var o = id ? find(id) : W.orders.filter(function (x) { return x.owner === W.me && ['assigned', 'picked'].indexOf(x.stage) !== -1; })[0]; if (!o) { return 'No tienes carreras en curso para cancelar.'; } o.stage = 'cancelled'; note('La tienda canceló #' + o.id + '.'); return 'La tienda canceló #' + o.id + '.'; },
		quita: function () { var o = W.orders.filter(function (x) { return x.owner === W.me && x.stage === 'assigned'; })[0]; if (!o) { return 'No tienes carreras por recoger que la tienda te pueda quitar.'; } o.owner = 3; note('La tienda pasó #' + o.id + ' a otro mensajero.'); return 'La tienda pasó #' + o.id + ' a otro mensajero.'; },
		recibido: function () { var c = 0; W.orders.forEach(function (o) { if (o.owner === W.me && o.stage === 'delivered' && !o.received) { o.received = true; c++; } }); note('La dependienta marcó «Dinero recibido» (' + c + ').'); return c ? 'La dependienta marcó «Dinero recibido» en ' + c + (c === 1 ? ' carrera.' : ' carreras.') : 'No había dinero por recibir.'; },
		acepta: function () { var o = W.orders.filter(function (x) { return x.pase && x.pase.from === W.me; })[0]; if (!o) { return 'No tienes ningún pase esperando.'; } o.owner = o.pase.to; var who = compaName(o.pase.to); o.pase = null; o.eta = ''; note(who + ' aceptó #' + o.id + '.'); return who + ' aceptó #' + o.id + ': ya no es tuya.'; },
		mepasan: function () { var id = 9000 + W.orders.length + 1; W.orders.push({ id: id, when: 'hoy · por la tarde', zone: 'Cerro', items: ['2× Toalla de baño — 9 USD c/u = 18 USD'], fee: 2200, kind: 'cash_usd', amount: 18, change: {}, cust: { name: 'Yanelis (práctica)', address: 'Calzada del Cerro #1820', ref: '', phone: '5350000010' }, owner: 2, stage: 'assigned', at: '', collected: null, transfer: false, received: false, incident: '', pase: { from: 2, to: W.me } }); note('Pedri te quiere pasar #' + id + '.'); return 'Pedri (práctica) te quiere pasar #' + id + '. Mira arriba en «Carreras».'; },
		nueva: function () { var id = 9000 + W.orders.length + 1; W.orders.push({ id: id, when: 'hoy · lo antes posible', zone: 'Centro Habana', items: ['1× Lámpara de mesa — 15 USD'], fee: 2100, kind: 'cash_usd', amount: 15, change: {}, cust: { name: 'Lisandra (práctica)', address: 'San Lázaro #410', ref: '', phone: '5350000009' }, owner: 0, stage: 'offered', at: '', collected: null, transfer: false, received: false, incident: '' }); note('Salió una carrera nueva #' + id + '.'); return 'Salió una carrera nueva: #' + id + '.'; }
	};

	load();
	window.PALLA_PRACTICA = {
		get online() { return W.online; },
		setOnline: function (v) { W.online = !!v; save(); if (v) { window.dispatchEvent(new Event('online')); } },
		event: function (k, id) { load(); var t = EVENTS[k] ? EVENTS[k](id) : ''; save(); return t; },
		reset: function () { W = fresh(); save(); try { Object.keys(localStorage).forEach(function (k) { if (k.indexOf('palla.p.') === 0) { localStorage.removeItem(k); } }); } catch (e) {} save(); },
		log: function () { return W.log.slice(); },
		/** Lo mismo que fetch() a la API de Pa'llá → { status, offline, data }. Sin «señal», falla como sin red. */
		request: function (path, body) {
			return new Promise(function (resolve, reject) {
				setTimeout(function () {
					load();
					if (!W.online) { reject(new TypeError('Sin señal (práctica)')); return; }
					var key = body && body.cid ? String(body.cid) : '';
					if (key && W.cids[key]) { resolve({ status: 200, offline: false, data: Object.assign({ replay: true }, W.cids[key]) }); return; }
					var data = path === 'cuenta' ? cuentaPractica() : path === 'hoy' ? hoy() : path.indexOf('historial') === 0 ? historial() : path === 'cojo' ? claim(body || {}) : path === 'carrera' ? action(body || {}) : path === 'hora' ? hora(body || {}) : path === 'pasar' ? pasar(body || {}) : path === 'pase' ? pase(body || {}) : path === 'disponible' ? { ok: true, disp: disponible(body || {}) } : path === 'tarifas' ? { ok: true, rows: (window.PALLA && window.PALLA.tarifas) || [] } : path === 'perfil' ? { ok: true, nombre: 'Mensajero de práctica', reputacion: { entregas: 0, aTiempo: 0, aceptadas: 0, canceladas: 0 }, parte: { tope: 3500, aviso: 2000, on: true } } : path.indexOf('perfil/') === 0 ? { ok: true, entregas: 0, semana: { actual: 0, anterior: 0 }, mes: { actual: 0, anterior: 0 } } : path === 'avisos' ? { ok: true, items: [], no_leidos: 0 } : path === 'avisos/leer' ? { ok: true } : { ok: true, practica: true };
					if (key) { W.cids[key] = data; }
					save();
					resolve({ status: data.code ? 404 : 200, offline: false, data: data });
				}, 250);
			});
		}
	};
})();
