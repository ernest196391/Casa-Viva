/* Pa'llá Bici v2 · telemetría de sesión con GPS del navegador. Sin hardware. */
(function (w) {
	'use strict';
	var KEY = 'palla.bici.v1';
	var state = { watch: null, last: null, speed: 0, denied: false };
	function todayKey() {
		var d = new Date();
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}
	function emptyDay() { return { km: 0, sec: 0, kcal: 0, pts: [], started: 0 }; }
	function load() {
		try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; }
	}
	function save(all) { try { localStorage.setItem(KEY, JSON.stringify(all)); } catch (e) {} }
	function day() {
		var all = load(), k = todayKey();
		if (!all[k]) { all[k] = emptyDay(); save(all); }
		return { all: all, k: k, d: all[k] };
	}
	function meters(a, b) {
		var r = Math.PI / 180;
		var x = Math.pow(Math.sin((b.lat - a.lat) * r / 2), 2) + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.pow(Math.sin((b.lon - a.lon) * r / 2), 2);
		return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(x)));
	}
	function onPos(p) {
		var c = p.coords;
		if (!c || c.accuracy > 80) { return; }
		var pt = { lat: c.latitude, lon: c.longitude, t: p.timestamp || Date.now() };
		var pack = day();
		if (state.last) {
			var dist = meters(state.last, pt);
			var dt = Math.max(1, (pt.t - state.last.t) / 1000);
			if (dist >= 25 && dist < 120 && dt >= 5) {
				pack.d.km += dist / 1000;
				pack.d.sec += dt;
				var peso = 74;
				try { peso = +((JSON.parse(localStorage.getItem('palla.v2.extra') || '{}').veh || {}).peso) || 74; } catch (eP) {}
				pack.d.kcal += (dist / 1000) * 28 * (peso / 74); // ~28 kcal/km en bici urbana, ajustado al peso
				pack.d.pts.push([+pt.lat.toFixed(5), +pt.lon.toFixed(5)]);
				if (pack.d.pts.length > 240) { pack.d.pts = pack.d.pts.slice(-240); }
			}
			var inst = c.speed != null && c.speed >= 0 ? c.speed * 3.6 : (dist / dt) * 3.6;
			state.speed = Math.max(0, Math.min(45, inst));
		} else {
			pack.d.started = pack.d.started || Date.now();
		}
		state.last = pt;
		save(pack.all);
		if (typeof w.PallaBiciOnTick === 'function') { w.PallaBiciOnTick(snapshot()); }
	}
	function start() {
		if (state.watch != null || !navigator.geolocation) { return; }
		try {
			state.watch = navigator.geolocation.watchPosition(onPos, function (err) {
				state.denied = !!(err && err.code === 1);
			}, { enableHighAccuracy: false, maximumAge: 8000, timeout: 12000 });
		} catch (e) { state.denied = true; }
	}
	function stop() {
		if (state.watch != null && navigator.geolocation) {
			try { navigator.geolocation.clearWatch(state.watch); } catch (e) {}
		}
		state.watch = null;
	}
	function snapshot() {
		var pack = day(), d = pack.d;
		var hours = d.sec / 3600;
		var avg = hours > 0.01 ? d.km / hours : 0;
		return {
			km: Math.round(d.km * 10) / 10,
			kmText: (Math.round(d.km * 10) / 10).toFixed(1).replace('.', ','),
			sec: Math.round(d.sec),
			min: Math.max(0, Math.round(d.sec / 60)),
			speed: Math.round(state.speed),
			avg: Math.round(avg * 10) / 10,
			kcal: Math.round(d.kcal),
			pts: d.pts.slice(),
			denied: state.denied
		};
	}
	function weekBars() {
		var all = load(), now = new Date(), out = [];
		var monday = new Date(now); monday.setDate(now.getDate() - ((now.getDay() + 6) % 7));
		for (var i = 0; i < 7; i++) {
			var d = new Date(monday); d.setDate(monday.getDate() + i);
			var k = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
			out.push({ km: all[k] ? all[k].km : 0, today: k === todayKey() });
		}
		return out;
	}
	w.PallaBici = { start: start, stop: stop, snapshot: snapshot, weekBars: weekBars };
})(window);
