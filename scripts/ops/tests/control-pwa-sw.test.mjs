// CV-MOBILE-001: ejecuta el service worker real de Control OS con dobles de red y caché.
// Comprueba que solo guarda style.css/app.js y nunca páginas autenticadas ni datos.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import zlib from 'node:zlib';

const root = new URL('../control-web/', import.meta.url);
const php = readFileSync(new URL('index.php', root), 'utf8');
const app = readFileSync(new URL('app.js', root), 'utf8');
const match = php.match(/<<<'CVSW'\n([\s\S]*?)\nCVSW;/);
assert.ok(match, 'service worker source not found in index.php');
const swSource = match[1].replace('__CV_SHELL_VERSION__', 'abc123abc123');
let checks = 0;
const ok = (cond, msg) => { assert.ok(cond, msg); checks++; };

function harness() {
  const listeners = {};
  const stores = new Map();
  const network = [];
  let offline = false;
  const caches = {
    async open(name) {
      if (!stores.has(name)) stores.set(name, new Map());
      const m = stores.get(name);
      return {
        async match(req) { return m.get(req.url); },
        async put(req, res) { m.set(req.url, res); },
        async keys() { return [...m.keys()].map(url => ({ url })); },
        async delete(req) { return m.delete(req.url); },
      };
    },
    async keys() { return [...stores.keys()]; },
    async delete(name) { return stores.delete(name); },
  };
  function fakeResponse(url, { status = 200, type = 'basic', contentType = 'text/javascript', cacheControl = '', redirected = false } = {}) {
    const headers = new Headers({ 'Content-Type': contentType });
    if (cacheControl) headers.set('Cache-Control', cacheControl);
    const r = { url, status, ok: status >= 200 && status < 300, type, redirected, headers, clone() { return r; } };
    return r;
  }
  let nextResponse = null;
  async function fetchMock(req) {
    network.push(req.url);
    if (offline) throw new TypeError('offline');
    return nextResponse ? nextResponse(req.url) : fakeResponse(req.url);
  }
  const self = {
    location: new URL('https://casaviva.company/control/?action=pwa-sw'),
    registration: { scope: 'https://casaviva.company/control/' },
    addEventListener(type, fn) { listeners[type] = fn; },
    skipWaiting() {}, clients: { claim: async () => {} },
  };
  vm.runInNewContext(swSource, { self, caches, fetch: fetchMock, URL, Response, Headers, Promise, Set });
  async function dispatch(url, { method = 'GET', mode = 'cors' } = {}) {
    let responded = null;
    const event = { request: { url, method, mode }, respondWith(p) { responded = Promise.resolve(p); } };
    listeners.fetch(event);
    return responded ? await responded : null;
  }
  return { listeners, stores, network, dispatch, fakeResponse,
    setOffline(v) { offline = v; }, setNext(fn) { nextResponse = fn; } };
}

// 1. Rutas de datos y autenticadas: el SW no intercepta (solo red del navegador).
{
  const h = harness();
  for (const [url, opts] of [
    ['https://casaviva.company/control/?action=state', {}],
    ['https://casaviva.company/control/?action=gateway-status', {}],
    ['https://casaviva.company/control/?action=task', { method: 'POST' }],
    ['https://casaviva.company/control/?action=decision', { method: 'POST' }],
    ['https://casaviva.company/control/?action=pwa-sw', {}],
    ['https://casaviva.company/control/?action=pwa-manifest', {}],
    ['https://casaviva.company/control/app.js?v=1&action=state', {}],
    ['https://casaviva.company/control/snapshot.json', {}],
    ['https://casaviva.company/wp-json/wp/v2/users/me', {}],
    ['https://casaviva.company/centro-operaciones/', { mode: 'navigate' }],
    ['https://evil.example/control/app.js', {}],
  ]) {
    ok((await h.dispatch(url, opts)) === null, 'must not intercept ' + url);
  }
  ok(h.stores.size === 0, 'no cache touched for data routes');
}

// 2. Navegación a /control/: siempre red; nunca se guarda la página autenticada.
{
  const h = harness();
  h.setNext(url => h.fakeResponse(url, { contentType: 'text/html; charset=utf-8' }));
  const res = await h.dispatch('https://casaviva.company/control/', { mode: 'navigate' });
  ok(res && res.status === 200, 'navigation served from network');
  ok([...h.stores.values()].every(m => m.size === 0), 'authenticated page not cached');
  h.setOffline(true);
  const off = await h.dispatch('https://casaviva.company/control/', { mode: 'navigate' });
  ok(off.status === 503 && off.headers.get('Cache-Control') === 'no-store', 'offline fallback is generic and no-store');
  const html = await off.text();
  ok(/Sin conexión/.test(html) && !/nonce|cv-access|tasks|decisions|snapshot/i.test(html), 'offline page has no private data');
  ok([...h.stores.values()].every(m => m.size === 0), 'offline did not create cached data');
}

// 3. Shell estático: cache-first por versión, una sola entrada por archivo.
{
  const h = harness();
  await h.dispatch('https://casaviva.company/control/app.js?v=aaa');
  await h.dispatch('https://casaviva.company/control/app.js?v=aaa');
  ok(h.network.filter(u => u.endsWith('app.js?v=aaa')).length === 1, 'versioned app.js served from cache the second time');
  await h.dispatch('https://casaviva.company/control/app.js?v=bbb');
  const store = h.stores.get('cv-control-shell-abc123abc123');
  ok(store && store.size === 1 && store.has('https://casaviva.company/control/app.js?v=bbb'), 'old app.js version evicted');
  h.setNext(url => h.fakeResponse(url, { contentType: 'text/css', cacheControl: 'private, max-age=0' }));
  await h.dispatch('https://casaviva.company/control/style.css?v=1');
  ok(!store.has('https://casaviva.company/control/style.css?v=1'), 'private response never cached');
  h.setNext(url => h.fakeResponse(url, { contentType: 'text/html', redirected: true }));
  await h.dispatch('https://casaviva.company/control/style.css?v=2');
  ok(!store.has('https://casaviva.company/control/style.css?v=2'), 'redirected (e.g. login) response never cached');
  h.setNext(url => h.fakeResponse(url, { contentType: 'application/json' }));
  await h.dispatch('https://casaviva.company/control/style.css?v=3');
  ok(!store.has('https://casaviva.company/control/style.css?v=3'), 'JSON never cached even on a shell path');
  ok((await h.dispatch('https://casaviva.company/control/app.js?v=1', { method: 'POST' })) === null, 'non-GET not intercepted');
}

// 4. Activación: borra solo versiones antiguas propias.
{
  const h = harness();
  h.stores.set('cv-control-shell-old000000000', new Map());
  h.stores.set('cv-control-shell-abc123abc123', new Map());
  h.stores.set('otra-app', new Map());
  let wait;
  h.listeners.activate({ waitUntil(p) { wait = p; } });
  await wait;
  ok(!h.stores.has('cv-control-shell-old000000000') && h.stores.has('cv-control-shell-abc123abc123') && h.stores.has('otra-app'), 'versioned cleanup');
}

// 5. Política declarada en el código: sin almacenamiento persistente de datos en el cliente.
ok(!/localStorage|sessionStorage|indexedDB/.test(app + swSource), 'no persistent client storage of data');
ok(!/cache\.(put|add)/.test(swSource.replace(/await cache\.put\(request,response\.clone\(\)\);/, '')) && !/addAll/.test(swSource), 'single guarded cache.put only');

// 6. Contrato de la pantalla HOY y registro del SW.
for (const id of ['hoy-age', 'hoy-stale', 'hoy-services', 'hoy-running', 'hoy-incidents', 'hoy-approvals', 'hoy-results', 'hoy-form', 'hoy-text']) {
  ok(php.includes('id="' + id + '"'), 'HOY section missing: ' + id);
}
ok(/<h2 id="hoy-title">Hoy<\/h2>/.test(php), 'HOY title');
ok(php.includes('https://github.com/ernest196391/casa-viva-centro-control/issues/1'), 'Registro Maestro link');
ok(/<\?php if \(\$canWrite\) \{ \?>\s*<form id="hoy-form">/.test(php), 'instruction field only for write access');
ok(app.includes("navigator.serviceWorker.register('./?action=pwa-sw',{scope:'./'})"), 'SW registration');
ok(/visibilitychange/.test(app) && /document\.hidden/.test(app), 'auto refresh respects visibility');
ok(/function renderHoy\(data\)/.test(app) && /renderHoy\(data\);/.test(app), 'HOY rendered from state');
ok(/submitTask\(\$\('hoy-text'\)\.value,'hoy'\)/.test(app) && app.includes("fetch('./?action=task'") && (app.match(/fetch\('\.\/\?action=task'/g) || []).length === 1, 'HOY instruction reuses the single existing task endpoint (shared submitTask)');
const hoyCode = app.slice(app.indexOf('// CV-MOBILE-001'));
ok(!/innerHTML|insertAdjacentHTML|eval\(/.test(hoyCode), 'HOY renders with textContent only');

// 7. Iconos PNG: dimensiones y transparencia (any) / borde opaco (maskable).
function decodePng(b64) {
  const buf = Buffer.from(b64, 'base64');
  assert.equal(buf.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
  let off = 8, w, h, idat = [];
  while (off < buf.length) {
    const len = buf.readUInt32BE(off), type = buf.subarray(off + 4, off + 8).toString('latin1');
    const data = buf.subarray(off + 8, off + 8 + len);
    if (type === 'IHDR') { w = data.readUInt32BE(0); h = data.readUInt32BE(4); assert.equal(data[8], 8); assert.equal(data[9], 6); }
    if (type === 'IDAT') idat.push(data);
    off += 12 + len;
  }
  const raw = zlib.inflateSync(Buffer.concat(idat));
  return { w, h, alpha: (x, y) => { assert.equal(raw[y * (w * 4 + 1)], 0); return raw[y * (w * 4 + 1) + 1 + x * 4 + 3]; } };
}
const icon = key => php.match(new RegExp("'" + key + "' => '([A-Za-z0-9+/=]+)'"))[1];
const i192 = decodePng(icon('192')), i512 = decodePng(icon('512')), mask = decodePng(icon('maskable-512'));
ok(i192.w === 192 && i192.h === 192 && i512.w === 512 && mask.w === 512, 'icon sizes');
ok(i512.alpha(0, 0) === 0 && i512.alpha(256, 256) === 255, 'any icon has rounded transparent corners');
ok(mask.alpha(0, 0) === 255 && mask.alpha(511, 511) === 255, 'maskable icon is full-bleed');

console.log(`Control OS service worker y HOY: ${checks} checks passed`);
