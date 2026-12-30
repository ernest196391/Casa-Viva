// Pa'llá 3.17.4 · Vale con todos los artículos, QR y pulido visual. Uso: node artifacts/tests/test-palla-vale-qr.mjs
import fs from 'node:fs';
import vm from 'node:vm';

const root = 'wordpress/casa-viva-dropship-core/assets/palla/';
const ui = fs.readFileSync(root + 'ui.js', 'utf8');
const extra = fs.readFileSync(root + 'extra.js', 'utf8');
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
  const window = {
    PALLA: { efectivoHora: '4:00 p. m.' },
    PALLA_TEXTOS: {},
    localStorage,
    addEventListener() {},
    dispatchEvent() {},
    requestAnimationFrame: (fn) => fn(),
    MutationObserver: function () { this.observe = function () {}; },
  };
  window.window = window;
  window.document = document;
  const ctx = vm.createContext({
    window, document, localStorage, console, setTimeout, clearTimeout, setInterval, Date, Math, JSON, String, Array, Object, MutationObserver: window.MutationObserver,
  });
  vm.runInContext(ui, ctx);
  vm.runInContext(extra, ctx);
  return window;
}

const checks = [];
const check = (name, ok) => checks.push([name, !!ok]);
const w = load();

const uno = {
  view: 'pedido',
  permisosOk: true,
  hoy: { yo: { name: 'Mensajero de práctica' } },
  carrera: {
    id: 9001, number: '9001', stage: 'pickup',
    customer: { name: 'Dasiel', address: 'Calle 15', zone: 'Siboney', phone: '5350000001' },
    items: ['4× Cojín decorativo — 11 USD c/u = 44 USD'],
    structured_items: [{ name: 'Cojín decorativo', variation: 'Beige · 45×45 cm', quantity: 4, unit_price: 11, line_total: 44, image_url: 'foto.svg' }],
    qr_url: 'CV-PEDIDO-9001', mensajero_nombre: 'Mensajero de práctica', comercio_nombre: 'Casa Viva',
    money: { productsText: '44 USD', gana: 2520 },
  },
  llegar: '#',
};
const htmlUno = w.PallaUI.pintar(uno);
check('vale 1 artículo: título y Ver QR', htmlUno.includes('Vale #9001') && htmlUno.includes('Ver QR') && htmlUno.includes('#vale-qr/9001'));
check('vale 1 artículo: foto, variante y precio', htmlUno.includes('4× Cojín decorativo') && htmlUno.includes('Beige · 45×45 cm') && htmlUno.includes('11 USD c/u = 44 USD') && htmlUno.includes('foto.svg'));
check('vale 1 artículo: no se queda en items[0] vacío', htmlUno.includes('>Artículos<') && htmlUno.includes('Casa Viva') && !htmlUno.includes('Revisar en tienda'));
check('vale conserva cobro, cliente y CTA', htmlUno.includes('$44 USD') && htmlUno.includes('Para la tienda') && htmlUno.includes('Antes de las 4:00 p.m.') && htmlUno.includes('Llamar') && htmlUno.includes('Volver al mapa'));
check('vale 1 artículo: foto abre lightbox', htmlUno.includes('data-act="vale-foto"') && htmlUno.includes('data-cap="Cojín decorativo · Beige · 45×45 cm"'));
check('vale sin copy duplicado ni check verde', !htmlUno.includes('Cobro en la puerta') && !htmlUno.includes('Cobrar 44 USD') && !htmlUno.includes('Llevar antes de las') && !htmlUno.includes('M5 12.5l4.2 4.2L19 7'));
check('vale usa lienzo propio', htmlUno.includes('bici-vale-page'));

const multi = {
  ...uno,
  carrera: {
    ...uno.carrera,
    id: 9002, number: '9002',
    items: ['1× Juego de sábanas — 25 USD', '2× Funda de almohada — 5 USD c/u = 10 USD'],
    structured_items: [
      { name: 'Juego de sábanas', variation: 'Blanco · Queen', quantity: 1, unit_price: 25, line_total: 25, image_url: '' },
      { name: 'Funda de almohada', variation: 'Blanco', quantity: 2, unit_price: 5, line_total: 10, image_url: '' },
    ],
    money: { productsText: '35 USD', gana: 1800 },
  },
};
const htmlMulti = w.PallaUI.pintar(multi);
check('vale varios: cabecera con N', htmlMulti.includes('Artículos (2)') && !htmlMulti.includes('Revisar en tienda'));
check('vale varios: pinta las dos líneas', htmlMulti.includes('1× Juego de sábanas') && htmlMulti.includes('2× Funda de almohada'));
check('vale varios: cifra limpia', htmlMulti.includes('$35 USD') && htmlMulti.includes('Para la tienda'));

const fallback = {
  ...uno,
  carrera: {
    id: 9010, number: '9010', stage: 'pickup',
    customer: { name: 'Ana', address: 'Calle 1', zone: 'Vedado' },
    items: ['1× Lámpara — 15 USD', '2× Toalla — 9 USD c/u = 18 USD'],
    money: { productsText: '33 USD', gana: 2000 },
  },
};
const htmlFall = w.PallaUI.pintar(fallback);
check('sin structured_items usa todas las líneas de items', htmlFall.includes('1× Lámpara — 15 USD') && htmlFall.includes('2× Toalla — 9 USD c/u = 18 USD'));
check('sin structured_items no muestra solo items[0]', htmlFall.includes('Artículos (2)'));

const qr = { ...uno, view: 'vale-qr' };
const htmlQr = w.PallaUI.pintar(qr);
check('QR: título, comercio y canvas', htmlQr.includes('QR del Vale #9001') && htmlQr.includes('Muéstralo al dependiente de Casa Viva') && htmlQr.includes('data-vale-qr="CV-PEDIDO-9001"'));
check('QR: resumen del dependiente', htmlQr.includes('Artículos') && htmlQr.includes('4× Cojín decorativo (Beige)') && htmlQr.includes('44 USD · Para Casa Viva') && htmlQr.includes('Mensajero de práctica'));
check('QR: Volver al vale y Cerrar', htmlQr.includes('Volver al vale') && htmlQr.includes('Cerrar') && htmlQr.includes('#pedido/9001'));
check('QR: zona blanca', htmlQr.includes('bx-qr-quiet') && htmlQr.includes('bici-vale-qr-page'));

const prepaid = {
  ...uno,
  carrera: {
    ...uno.carrera,
    money: { productsText: '44 USD', gana: 2520, prepaid: true },
  },
};
const htmlPre = w.PallaUI.pintar(prepaid);
check('vale pagado: Pagado y No cobrar', htmlPre.includes('Pagado') && htmlPre.includes('No cobrar') && !htmlPre.includes('$44 USD') && !htmlPre.includes('Antes de las'));

check('práctica 9001/9003/9007 traen structured_items y CV-PEDIDO', /9001: \[\{ name: 'Cojín decorativo'/.test(practica) && /9003: \[\{ name: 'Pedido de práctica'/.test(practica) && /9007: \[\{ name: 'Ventilador recargable'/.test(practica) && practica.includes("qr_url: o.qr_url || ('CV-PEDIDO-' + o.id)"));
check('qrTexto cae a CV-PEDIDO-<id>', w.PallaExtra.qrTexto({ id: 9007 }) === 'CV-PEDIDO-9007');
check('valeItems sin structured usa todas las líneas', w.PallaExtra.valeItems({ items: ['a', 'b'] }).length === 2);
check('cifraVale pone $ y USD', w.PallaExtra.cifraVale({ money: { productsText: '95 USD' } }) === '$95 USD');
check('cifraVale conserva miles y decimales', w.PallaExtra.cifraVale({ money: { productsText: '1.250,50 USD' } }) === '$1.250,50 USD');
check('cifraVale usa products.USD sin recortar miles', w.PallaExtra.cifraVale({ money: { products: { USD: 1250.5 }, productsText: '1.250,50 USD' } }) === '$1.250,50 USD');
check('captionItem junta nombre y variante', w.PallaExtra.captionItem({ name: 'Alfombra decorativa 180 × 240 cm', variation: 'Diseño: Mármol vino y gris' }) === 'Alfombra decorativa 180 × 240 cm · Diseño: Mármol vino y gris');
check('lightbox: overlay, cierre, pellizco y doble toque', extra.includes('bx-foto-lb') && extra.includes('← Cerrar') && extra.includes('fotoLb.scale') && extra.includes('2.2') && extra.includes('Escape'));

const failed = checks.filter(([, ok]) => !ok).map(([name]) => name);
if (failed.length) {
  console.error(`FAIL vale-qr: ${failed.join(', ')}`);
  process.exit(1);
}
console.log(`ok vale-qr ${checks.length}/${checks.length}`);
process.exit(0);
