// Pa'llá · cobro $0 de reposición (#13702). Uso: node artifacts/tests/test-palla-cobro-cero.mjs
import fs from 'node:fs';
import vm from 'node:vm';

const root = 'wordpress/casa-viva-dropship-core/assets/palla/';
const ui = fs.readFileSync(root + 'ui.js', 'utf8');
const extra = fs.readFileSync(root + 'extra.js', 'utf8');
const app = fs.readFileSync(root + 'app.js', 'utf8');
const practica = fs.readFileSync(root + 'practica.js', 'utf8');

function load() {
  const store = {};
  const localStorage = {
    getItem: (k) => (k in store ? store[k] : null),
    setItem: (k, v) => { store[k] = String(v); },
  };
  const document = {
    readyState: 'complete',
    documentElement: { classList: { toggle() {}, add() {}, remove() {} } },
    body: { classList: { toggle() {}, add() {}, remove() {} } },
    getElementById: () => null,
    querySelector: () => null,
    querySelectorAll: () => [],
    addEventListener() {},
  };
  const navigator = { userAgent: 'Mozilla/5.0 (Linux; Android 13)', standalone: false };
  const window = {
    PALLA: { efectivoHora: '4:00 p. m.' },
    PALLA_TEXTOS: {},
    localStorage,
    navigator,
    addEventListener() {},
    dispatchEvent() {},
    requestAnimationFrame: (fn) => fn(),
    MutationObserver: function () { this.observe = function () {}; },
    matchMedia: () => ({ matches: false, addEventListener() {} }),
  };
  window.window = window;
  window.document = document;
  const ctx = vm.createContext({
    window, document, localStorage, navigator, console, setTimeout, clearTimeout, setInterval: () => 0, clearInterval() {}, Date, Math, JSON, String, Array, Object, MutationObserver: window.MutationObserver,
  });
  vm.runInContext(ui, ctx);
  vm.runInContext(extra, ctx);
  return window;
}

const checks = [];
const check = (name, ok) => checks.push([name, !!ok]);
const w = load();

function money13702() {
  return {
    after: false, prepaid: false, unknown: false, zero: true, transfer: false,
    products: { USD: 0 }, productsText: '', productUsd: 0, amountDue: 0,
    charge: 'Producto pagado ($0). Cobrar solo mensajería · 8.000 CUP',
    chargeShort: 'Solo mensajería: 8.000 CUP',
    fee: 8000, feeText: '8.000 CUP', bring: 'Nada', gana: 7200,
  };
}
function moneyFullZero() {
  return {
    after: false, prepaid: false, unknown: false, zero: true, transfer: false,
    products: { USD: 0 }, productsText: '', productUsd: 0, amountDue: 0,
    charge: 'Ya pagado ($0). Sin cobro en puerta.',
    chargeShort: 'Sin cobro en puerta',
    fee: 0, feeText: '0 CUP', bring: 'Nada', gana: 0,
  };
}
function moneyCod() {
  return {
    after: false, prepaid: false, unknown: false, zero: false, transfer: false,
    products: { USD: 95 }, productsText: '95 USD', productUsd: 95, amountDue: 95,
    charge: '95 USD en efectivo', chargeShort: '95 USD',
    fee: 1800, feeText: '1.800 CUP', bring: '95 USD', gana: 1620,
  };
}
function moneyMissing() {
  return {
    after: false, prepaid: false, unknown: true, zero: false, transfer: false,
    products: {}, productsText: '', productUsd: 36, amountDue: null,
    charge: 'Efectivo CUP — pregunta la tasa en la tienda.', chargeShort: 'Pregunta',
    fee: 1800, feeText: '1.800 CUP', bring: 'Lo que cobres', gana: 1620,
  };
}
function moneyZelle() {
  return {
    after: false, prepaid: true, unknown: false, zero: false, transfer: false,
    products: {}, productsText: '', productUsd: 36, amountDue: 0,
    charge: 'Nada de productos: ya pagó por Zelle.', chargeShort: 'Nada',
    fee: 1800, feeText: '1.800 CUP', bring: 'Nada', gana: 1620,
  };
}

function carrera(money, extraC) {
  return Object.assign({
    id: 13702, number: '13702', stage: 'route', arrived: true,
    customer: { name: 'Cliente', first: 'Cliente', address: 'Calle 1', zone: 'Plaza', phone: '5350000000' },
    items: ['1× Reposición'],
    structured_items: [{ name: 'Reposición', variation: '', quantity: 1, unit_price: 0, line_total: 0, image_url: '' }],
    qr_url: 'CV-PEDIDO-13702', mensajero_nombre: 'Mensajero', comercio_nombre: 'Casa Viva',
    money,
  }, extraC || {});
}

const oferta = w.PallaUI.pintar({
  view: 'carreras', permisosOk: true, hoy: { yo: { name: 'Mensajero' } },
  offers: [{ id: 13702, number: '13702', zone: 'Plaza', fee: 8000, feeText: '8.000 CUP', collect: 'Solo mensajería · 8.000 CUP', from: 'Casa Viva · Nuevo Vedado' }],
});
check('a) oferta #13702: Solo mensajería, sin Pregunta', oferta.includes('Solo mensajería · 8.000 CUP') && !oferta.includes('Pregunta') && !oferta.includes('El vale no dice cuánto cobrar'));

const vale = w.PallaUI.pintar({ view: 'pedido', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(money13702(), { stage: 'pickup' }), llegar: '#' });
check('a) vale #13702: producto pagado y solo mensajería', vale.includes('Producto pagado ($0)') && vale.includes('Solo mensajería: 8.000 CUP') && vale.includes('bici-vale-page') && !vale.includes('Pregunta') && !vale.includes('Cobrar Pregunta') && !vale.includes('El vale no dice cuánto cobrar'));

const vivo = w.PallaUI.pintar({ view: 'carrera', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(money13702()), llegar: '#' });
check('a) carrera #13702: cobro de mensajería y slider Entregado', vivo.includes('8.000 CUP') && vivo.includes('Desliza para entregar') && !vivo.includes('Pregunta') && !vivo.includes('El vale no dice cuánto cobrar') && !vivo.includes('disabled'));

const vale0 = w.PallaUI.pintar({ view: 'pedido', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(moneyFullZero(), { id: 13703, number: '13703', stage: 'pickup' }), llegar: '#' });
check('b) todo $0: sin cobro en puerta, sin Pregunta', (vale0.includes('Ya pagado ($0)') || vale0.includes('Sin cobro en puerta')) && !vale0.includes('Pregunta') && !vale0.includes('El vale no dice cuánto cobrar'));

const vivo0 = w.PallaUI.pintar({ view: 'carrera', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(moneyFullZero(), { id: 13703, number: '13703' }), llegar: '#' });
check('b) todo $0: Entregado habilitado', vivo0.includes('Desliza para entregar') && !vivo0.includes('Pregunta'));

const valeCod = w.PallaUI.pintar({ view: 'pedido', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(moneyCod(), { id: 14000, number: '14000', stage: 'pickup' }), llegar: '#' });
check('c) COD 95 USD: cobro de productos igual', valeCod.includes('$95 USD') && valeCod.includes('Para la tienda') && !valeCod.includes('Solo mensajería') && !valeCod.includes('Pregunta'));

const valeMiss = w.PallaUI.pintar({ view: 'pedido', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(moneyMissing(), { id: 14001, number: '14001', stage: 'pickup' }), llegar: '#' });
check('d) cifra faltante: sigue pidiendo a la tienda', valeMiss.includes('Pregunta') && !valeMiss.includes('Producto pagado ($0)'));
check('cifraVale $0: solo mensajería', w.PallaExtra.cifraVale({ money: money13702() }) === 'Solo mensajería: 8.000 CUP');
check('cifraVale $0 total: sin cobro', w.PallaExtra.cifraVale({ money: moneyFullZero() }) === 'Sin cobro en puerta');

const valeZelle = w.PallaUI.pintar({ view: 'pedido', permisosOk: true, hoy: { yo: { name: 'Mensajero' } }, carrera: carrera(moneyZelle(), { id: 14002, number: '14002', stage: 'pickup' }), llegar: '#' });
check('e) Zelle: Pagado y No cobrar', valeZelle.includes('Pagado') && valeZelle.includes('No cobrar') && !valeZelle.includes('Pregunta') && !valeZelle.includes('Solo mensajería'));

check('app.js: cifraFalta no trata zero como unknown', app.includes('function cifraFalta') && app.includes('m.zero') && !app.includes('mm.unknown && !mm.prepaid'));
check('practica.js: 0 explícito no es unknown', practica.includes('var zero = !a.prepaid && a.known && !moneyText(products)'));
check('ui.js: cobroCero y cifraFalta', ui.includes('function cifraFalta') && ui.includes('function cobroCero'));

let failed = 0;
for (const [name, ok] of checks) {
  console.log((ok ? 'ok   ' : 'FAIL ') + name);
  if (!ok) failed++;
}
if (failed) {
  console.error(failed + ' fallos');
  process.exit(1);
}
console.log(checks.length + '/' + checks.length);
process.exit(0);
