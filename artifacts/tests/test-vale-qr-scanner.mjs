// Prefijo multi-comercio del QR del vale y regex del escáner de ventas/mensajería.
// Desde la raíz: node artifacts/tests/test-vale-qr-scanner.mjs
import fs from 'node:fs';
import vm from 'node:vm';

const dir = 'wordpress/casa-viva-dropship-core';
const vale = fs.readFileSync(`${dir}/includes/class-cvd-public-vale.php`, 'utf8');
const delivery = fs.readFileSync(`${dir}/assets/delivery.js`, 'utf8');
const sales = fs.readFileSync(`${dir}/assets/sales.js`, 'utf8');
const qrJs = fs.readFileSync(`${dir}/assets/public-vale-qr.js`, 'utf8');
const qrLib = fs.readFileSync(`${dir}/assets/qr-code.js`, 'utf8');

let runs = 0;
function assert(condition, message) {
  runs++;
  if (!condition) {
    console.error(`FALLA vale QR: ${message}`);
    process.exit(1);
  }
}

const NEW = '/(?:[A-Z]{2,6}-PEDIDO-)?(\\d+)/i';
const OLD = '/(?:CV-PEDIDO-)?(\\d+)/i';
assert(delivery.includes(NEW), 'delivery.js no usa el regex multi-comercio');
assert(sales.includes(NEW), 'sales.js no usa el regex multi-comercio');
assert(!delivery.includes(OLD), 'delivery.js todavía usa el regex solo CV');
assert(!sales.includes(OLD), 'sales.js todavía usa el regex solo CV');
assert(delivery.includes('cvd_delivery_pickup'), 'delivery.js perdió la lógica de recogida firmada');
assert(delivery.includes('url.searchParams.get("action")==="cvd_delivery_pickup"'), 'delivery.js ya no confirma cvd_delivery_pickup');

assert(vale.includes("apply_filters( 'cvd_order_qr_prefix'"), 'el vale no expone el filtro de prefijo');
assert(vale.includes('order_qr_payload'), 'el vale no construye la carga útil del QR');
assert(vale.includes('Toca para ampliar'), 'falta el texto Toca para ampliar');
assert(vale.includes('>Cerrar<') && vale.includes('>Atrás<'), 'faltan Cerrar/Atrás en el overlay');
assert(vale.indexOf('id="cvd-vale-qr-overlay"') > vale.indexOf('</main>'), 'el overlay del QR debe quedar fuera de main para no quedar inerte');
assert(vale.includes('#FFFFFF') && vale.includes('#F7F7F8') && vale.includes('#0D3B45'), 'el vale no usa la paleta CORE 2.0');
assert(!vale.includes('pickup_url') && !vale.includes('CVD_Delivery') && !vale.includes('cvd_delivery_pickup'), 'el vale público no debe codificar el QR firmado de recogida');
assert(vale.includes('assets/qr-code.js') && vale.includes('assets/public-vale-qr.js'), 'el vale no carga el generador QR local');
assert(!/chart\.googleapis|api\.qrserver|qrcode\.tec-it/i.test(vale + qrJs), 'hay una API externa de QR');
assert(qrJs.includes('CVQRCode.toString') && qrJs.includes('type: "svg"'), 'el QR del vale no se pinta en SVG');
assert(qrJs.includes('inert') && qrJs.includes('trapTab') && qrJs.includes('event.key !== "Tab"'), 'el overlay del QR no retiene el foco del teclado');

const scan = /(?:[A-Z]{2,6}-PEDIDO-)?(\d+)/i;
const cases = [
  ['CV-PEDIDO-2963', '2963'],
  ['cv-pedido-2963', '2963'],
  ['TH-PEDIDO-2963', '2963'],
  ['EH-PEDIDO-12', '12'],
  ['2963', '2963'],
  ['#2963', '2963'],
];
for (const [raw, id] of cases) {
  const match = raw.match(scan);
  assert(match && match[1] === id, `el escáner no lee ${raw} como ${id}`);
}

const pickup = 'https://casaviva.company/wp-admin/admin-post.php?action=cvd_delivery_pickup&order_id=2963&token=ABC';
assert(pickup.includes('cvd_delivery_pickup'), 'el caso de recogida de control no es una URL firmada');
assert(!/^CV-PEDIDO-\d+$/.test(pickup), 'la URL de recogida no debe confundirse con la carga útil pública');

const sandbox = { window: {}, document: { createElement() { return { getContext() { return {}; }, style: {} }; } } };
sandbox.window = sandbox;
vm.createContext(sandbox);
vm.runInContext(qrLib, sandbox);
assert(sandbox.CVQRCode && typeof sandbox.CVQRCode.create === 'function', 'qr-code.js no expone CVQRCode');
const created = sandbox.CVQRCode.create('CV-PEDIDO-2963', { errorCorrectionLevel: 'M' });
assert(created && created.modules && created.modules.size >= 21, 'no se pudo generar el QR de CV-PEDIDO-2963');
const other = sandbox.CVQRCode.create('TH-PEDIDO-2963', { errorCorrectionLevel: 'M' });
assert(other && other.modules && other.modules.size >= 21, 'no se pudo generar el QR de TH-PEDIDO-2963');

console.log(`OK vale QR: ${runs} comprobaciones`);
