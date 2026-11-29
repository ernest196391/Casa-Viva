// CV-MOBILE-001 (regresión de la revisión de Codex en PR #332): ejecuta el app.js real con un DOM mínimo.
// 1) El envío desde HOY conserva el texto hasta confirmar, deja visible el error/confirmación y no duplica envíos.
// 2) El estado de Sincronización se evalúa con su propia evidencia, nunca con los diagnósticos del VPS.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const appSource = readFileSync(new URL('../control-web/app.js', import.meta.url), 'utf8');
let checks = 0;
const ok = (cond, msg) => { assert.ok(cond, msg); checks++; };
const eq = (a, b, msg) => { assert.equal(a, b, msg); checks++; };

class Node_ {
  constructor(tag = 'div') {
    this.tagName = tag; this.children = []; this._text = ''; this.value = ''; this.hidden = false; this.disabled = false;
    this.className = ''; this.dataset = {}; this.listeners = {}; this.attrs = {}; this.content = '';
    const set = new Set(); this.classList = { toggle: (c, on) => { if (on === undefined ? !set.has(c) : on) set.add(c); else set.delete(c); }, add: c => set.add(c), remove: c => set.delete(c), contains: c => set.has(c) };
  }
  get textContent() { return this._text + this.children.map(c => c.textContent).join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
  append(...n) { this.children.push(...n.filter(x => x instanceof Node_)); }
  replaceChildren(...n) { this._text = ''; this.children = n; }
  addEventListener(t, fn) { (this.listeners[t] ||= []).push(fn); }
  async dispatch(t, ev = {}) { for (const fn of this.listeners[t] || []) await fn({ preventDefault() {}, target: this, ...ev }); }
  requestSubmit() { return this.dispatch('submit'); }
  setAttribute(k, v) { this.attrs[k] = v; }
  querySelector() { return this.submitButton || null; }
  querySelectorAll() { return []; }
  closest() { return null; }
  scrollIntoView() {} focus() {} after() {}
}

function boot() {
  const nodes = new Map();
  const get = id => { if (!nodes.has(id)) nodes.set(id, new Node_()); return nodes.get(id); };
  const task = get('task-form'); task.submitButton = new Node_('button');
  const hoy = get('hoy-form'); hoy.submitButton = new Node_('button');
  const documentListeners = {};
  const document = {
    hidden: false,
    getElementById: get,
    createElement: t => new Node_(t),
    querySelector: sel => sel.includes('cv-access') ? { content: 'write' } : sel.includes('cv-nonce') ? { content: 'nonce' } : null,
    querySelectorAll: () => [],
    addEventListener: (t, fn) => { (documentListeners[t] ||= []).push(fn); },
  };
  const posts = []; let pending = null;
  const now = () => Date.now();
  const context = {
    document, console, Date, Math, Number, String, Array, Object, JSON, Set, Error, TypeError, Promise, AbortController, URL,
    navigator: { onLine: true }, window: { addEventListener() {}, isSecureContext: false },
    setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0,
    fetch: async (url, opts = {}) => {
      if (String(url).includes('action=task')) {
        posts.push(JSON.parse(opts.body).text);
        return await new Promise((resolve, reject) => { pending = { resolve, reject }; });
      }
      throw new TypeError('sin red en la prueba');
    },
  };
  vm.createContext(context);
  vm.runInContext(appSource, context);
  context.showTab = () => { context.__tabCalls = (context.__tabCalls || 0) + 1; };
  return { context, get, posts, hoy, task, settle: (ok_, body) => pending.resolve({ ok: ok_, json: async () => body }), fail: () => pending.reject(new TypeError('Failed to fetch')), now };
}
const flush = () => new Promise(r => setImmediate(r));

// ---------- 1. Envío desde HOY ----------
{
  const t = boot();
  const text = 'Revisa los errores del bot hoy';
  t.get('hoy-text').value = text;
  const first = t.hoy.dispatch('submit');
  await flush();
  ok(t.hoy.submitButton.disabled && t.task.submitButton.disabled, 'botones deshabilitados mientras hay un envío en vuelo');
  eq(t.get('hoy-feedback').textContent, 'Enviando solicitud…', 'HOY muestra el envío en curso');
  await t.hoy.dispatch('submit');           // doble toque
  await t.task.dispatch('submit');          // otro formulario durante el vuelo
  await flush();
  eq(t.posts.length, 1, 'un solo POST aunque se pulse varias veces (guarda en vuelo compartida)');
  eq(t.posts[0], text, 'el POST lleva el texto de HOY');

  t.settle(false, { success: false, data: { message: 'La sesión venció. Recarga la página.' } }); await first; await flush();
  eq(t.get('hoy-text').value, text, 'error del servidor: el texto de HOY se conserva');
  ok(t.get('hoy-feedback').textContent.includes('La sesión venció') && t.get('hoy-feedback').textContent.includes('Tu texto sigue aquí'), 'error visible en HOY, no solo en el panel oculto');
  ok(!t.hoy.submitButton.disabled && !t.task.submitButton.disabled, 'botones habilitados tras el error');

  const second = t.hoy.dispatch('submit'); await flush();
  t.fail(); await second; await flush();
  eq(t.get('hoy-text').value, text, 'fallo de red: el texto se conserva');
  ok(t.get('hoy-feedback').textContent.includes('No pude confirmar la recepción'), 'mensaje de recepción sin confirmar en HOY');
  eq(t.posts.length, 2, 'reintento manual explícito = nueva petición');

  const third = t.hoy.dispatch('submit'); await flush();
  t.settle(true, { success: true, data: { id: 'abc123', message: 'Guardado en Control OS.' } }); await third; await flush();
  eq(t.get('hoy-text').value, '', 'tras confirmar la recepción se limpia el texto');
  ok(t.get('hoy-feedback').textContent.includes('Solicitud recibida'), 'confirmación visible en HOY');
  ok(!t.context.__tabCalls, 'HOY no cambia de pestaña al enviar: la confirmación sigue a la vista');
  ok(!t.hoy.submitButton.disabled, 'botón habilitado tras la confirmación');
}

// ---------- 2. Sincronización con evidencia propia ----------
{
  const t = boot();
  t.get('hoy-text').value = 'Revisa la primera instrucción';
  t.get('task-text').value = 'Borrador diferente del asistente';
  const sending = t.hoy.dispatch('submit'); await flush();
  t.get('hoy-text').value = 'Nueva instrucción escrita durante la espera';
  t.settle(true, { success: true, data: { id: 'draft-safe' } }); await sending; await flush();
  eq(t.get('hoy-text').value, 'Nueva instrucción escrita durante la espera', 'confirmación anterior conserva un nuevo borrador en HOY');
  eq(t.get('task-text').value, 'Borrador diferente del asistente', 'HOY no borra el borrador del asistente');
}
{
  const t = boot();
  t.get('task-text').value = 'Instrucción del asistente';
  t.get('hoy-text').value = 'Borrador independiente de HOY';
  const sending = t.task.dispatch('submit'); await flush();
  t.settle(true, { success: true, data: { id: 'assistant-safe' } }); await sending; await flush();
  eq(t.get('task-text').value, '', 'confirmación limpia solo el origen cuando no cambió');
  eq(t.get('hoy-text').value, 'Borrador independiente de HOY', 'el asistente no borra HOY');
}

{
  const t = boot();
  const iso = min => new Date(Date.now() - min * 60000).toISOString();
  const run = data => {
    vm.runInContext('state.data=__d;renderHoy(__d)', Object.assign(t.context, { __d: data }));
    const row = t.get('hoy-services').children.find(a => a.children[0].textContent === 'Sincronización');
    return { text: row.children[1].textContent, cls: row.className };
  };
  const base = { tasks: [], decisions: [], findings: [], approval_complete: true, pending_complete: true };
  const infraOk = at => ({ at, ok: true, vivabot: { status: 'online' }, receiver: { status: 'online' }, bridge: { status: 'active' } });

  // Snapshot principal viejo + VPS reciente (fallback por 402): la sincronización NO puede salir en verde.
  let r = run({ ...base, at: iso(30), system: { control_sync: { status: 'online', at: iso(30) } }, infrastructure: infraOk(iso(0.5)) });
  eq(r.text, 'Sin estado reciente', 'VPS reciente no valida una sincronización vencida');
  ok(!/\bok\b/.test(r.cls), 'tarjeta de sincronización no verde con snapshot viejo');
  const vps = t.get('hoy-services').children.find(a => a.children[0].textContent === 'VivaBot');
  eq(vps.children[1].textContent, 'En ejecución', 'los servicios del VPS sí usan su diagnóstico reciente');

  // Snapshot reciente pero control_sync con fecha propia vieja.
  r = run({ ...base, at: iso(0.5), system: { control_sync: { status: 'online', at: iso(30) } } });
  eq(r.text, 'Sin estado reciente', 'fecha propia vieja de control_sync = sin estado reciente');
  ok(!/\bok\b/.test(r.cls), 'no verde con fecha propia vieja');

  // Sin evidencia propia: desconocido, no verde.
  r = run({ ...base, at: iso(0.5), system: {}, infrastructure: infraOk(iso(0.2)) });
  eq(r.text, 'Sin comprobar', 'sin control_sync = sin comprobar');
  ok(!/\bok\b/.test(r.cls), 'sin evidencia no es verde');
  r = run({ ...base, at: iso(0.5), system: { control_sync: { status: 'online' } } });
  eq(r.text, 'Sin estado reciente', 'control_sync sin fecha propia no se acepta como vigente');

  // Todo vigente: verde.
  r = run({ ...base, at: iso(0.5), system: { control_sync: { status: 'online', at: iso(0.4) } } });
  eq(r.text, 'En ejecución', 'evidencia propia vigente = verde');
  ok(/\bok\b/.test(r.cls), 'tarjeta verde con evidencia vigente');
  // Estado propio malo sigue siendo malo.
  r = run({ ...base, at: iso(0.5), system: { control_sync: { status: 'failed', at: iso(0.4) } } });
  ok(/\bbad\b/.test(r.cls), 'fallo propio de control_sync se muestra como problema');
}

console.log(`Control OS HOY (envío y sincronización): ${checks} checks passed`);
