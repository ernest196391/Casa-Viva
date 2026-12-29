(() => {
  const CFG = window.PALLA_ADMIN || {};
  const root = document.getElementById("palla-admin-root");
  let cashPanel = null;
  const state = {
    tab: (location.hash || "#envivo").replace("#", "") || "envivo",
    loading: true, refreshing: false, data: null,
    showAllLiveDrivers: false, liveDriversOpen: false, driverFilter: "todos", driverSearch: "", smsPick: {}, smsSecret: "", smsTest: null,
    modal: null, lightbox: null, toast: "", toastKind: "", toastTimer: null, tariffsDraft: null,
    busy: "",
  };
  if (!["envivo", "choferes", "caja", "tarifas"].includes(state.tab)) state.tab = "envivo";
  const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const cup = (n) => String(Math.round(Number(n || 0))).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + " CUP";
  const initials = (name) => String(name || "?").trim().split(/\s+/).slice(0, 2).map((w) => w[0] || "").join("").toUpperCase() || "?";

  function showToast(msg, kind = "ok") {
    state.toast = msg; state.toastKind = kind; clearTimeout(state.toastTimer); render();
    state.toastTimer = setTimeout(() => { state.toast = ""; render(); }, kind === "err" ? 6000 : 3500);
  }
  function showError(msg) { showToast(msg || "No se pudo completar la acción.", "err"); }
  function modalError(msg) {
    if (state.modal) state.modal.error = msg || "No se pudo completar la acción.";
    showError(msg);
  }
  function modalErrorHtml() {
    const m = state.modal;
    return m && m.error ? '<div class="pa-modal-error" role="alert">' + esc(m.error) + "</div>" : "";
  }
  function busyAttr(key) { return state.busy === key ? ' disabled aria-busy="true"' : ""; }
  function busyLabel(key, label, loadingLabel) { return state.busy === key ? loadingLabel : label; }

  async function refreshNonce() {
    try {
      const r = await fetch(CFG.panelUrl || "/palla/admin/", { credentials: "same-origin", cache: "no-store" });
      const html = await r.text();
      const m = html.match(/"nonce":"([a-f0-9]+)"/);
      if (m) { CFG.nonce = m[1]; return true; }
    } catch (e) {}
    return false;
  }

  async function api(path, opts = {}, retried = false) {
    let res;
    try {
      res = await fetch(CFG.api + path, {
        method: opts.method || "GET", credentials: "same-origin", cache: "no-store",
        headers: { "Content-Type": "application/json", "X-WP-Nonce": CFG.nonce || "" },
        body: opts.body ? JSON.stringify(opts.body) : undefined,
      });
    } catch (e) {
      throw new Error("Sin conexión. Revisa los datos o el wifi y vuelve a intentarlo.");
    }
    const text = await res.text();
    let json = {};
    try { json = JSON.parse(text); } catch (e) { json = {}; }
    const code = json && json.code ? String(json.code) : "";
    if ((res.status === 403 || res.status === 401) && code === "rest_cookie_invalid_nonce" && !retried) {
      if (await refreshNonce()) return api(path, opts, true);
      throw new Error("La sesión del panel caducó. Recarga la página y vuelve a intentarlo.");
    }
    if ((res.status === 401 || res.status === 403) && !json.message) {
      throw new Error("Tu sesión no tiene permiso o caducó. Recarga la página y vuelve a entrar.");
    }
    if (!res.ok || json.ok === false) {
      throw new Error((json && json.message) || ("No se pudo completar la acción (error " + res.status + ")."));
    }
    return json;
  }

  async function loadOverview(silent = false) {
    if (!silent) state.loading = true;
    state.refreshing = true; render();
    try {
      const data = await api("/overview");
      state.data = data;
      state.tariffsDraft = JSON.parse(JSON.stringify(data.tariffs));
    } catch (e) { showError(e.message || "Error al cargar el panel."); }
    finally { state.loading = false; state.refreshing = false; render(); }
  }

  function urlBase64ToUint8Array(b64) {
    const pad = "=".repeat((4 - (b64.length % 4)) % 4);
    const raw = atob((b64 + pad).replace(/-/g, "+").replace(/_/g, "/"));
    const out = new Uint8Array(raw.length);
    for (let i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }

  async function activatePush() {
    if (!("serviceWorker" in navigator) || !("PushManager" in window)) {
      showToast("Este navegador no admite avisos push. Abre el panel en Chrome o Safari."); return;
    }
    if (!CFG.vapidKey) { showToast("Falta la clave push en el servidor."); return; }
    try {
      const perm = await Notification.requestPermission();
      if (perm !== "granted") { showToast("Permiso de avisos bloqueado en este móvil."); return; }
      const reg = await navigator.serviceWorker.register(CFG.swUrl || "/palla/sw.js", { scope: "/palla/" });
      await navigator.serviceWorker.ready;
      let sub = await reg.pushManager.getSubscription();
      if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(CFG.vapidKey) });
      const r = await api("/push/subscribe", { method: "POST", body: { endpoint: sub.endpoint } });
      if (state.data) state.data.push = r.push;
      showToast(r.message || "Avisos push activados."); render();
    } catch (e) { showToast(e.message || "No se pudieron activar los avisos."); }
  }

  async function openDriverSheet(id) {
    state.modal = { type: "driver", loading: true, id }; render();
    try { const detail = await api("/driver/" + id); state.modal = { type: "driver", loading: false, detail }; }
    catch (e) { state.modal = null; showToast(e.message); }
    render();
  }

  async function runDriverAction(id, action, reason = "") {
    if (state.busy) return;
    state.busy = "driver"; if (state.modal) state.modal.error = ""; render();
    try {
      const r = await api("/driver/" + id + "/action", { method: "POST", body: { action, reason } });
      state.busy = "";
      showToast(r.message || "Listo."); await loadOverview(true);
      if (state.modal && state.modal.type === "driver") await openDriverSheet(id);
    } catch (e) { state.busy = ""; modalError(e.message); }
  }

  async function submitReassign(orderId, messengerId) {
    if (state.busy) return;
    const sel = root.querySelector("[data-reassign-select]");
    if (sel) messengerId = Number(sel.value || 0);
    if (!messengerId) { modalError("Elige un chofer."); return; }
    state.busy = "reassign"; state.modal.error = ""; render();
    try {
      const r = await api("/ride/" + orderId + "/reassign", { method: "POST", body: { messenger_id: messengerId } });
      state.busy = ""; state.modal = null; showToast(r.message || "Carrera reasignada."); await loadOverview(true);
    } catch (e) { state.busy = ""; modalError(e.message); }
  }

  async function submitCancel(orderId, reason) {
    if (state.busy) return;
    const inp = root.querySelector("[data-cancel-reason]");
    if (inp) reason = inp.value;
    state.busy = "cancel"; state.modal.error = ""; render();
    try {
      const r = await api("/ride/" + orderId + "/cancel", { method: "POST", body: { reason } });
      state.busy = ""; state.modal = null; showToast(r.message || "Carrera cancelada."); await loadOverview(true);
    } catch (e) { state.busy = ""; modalError(e.message); }
  }

  function openPaymentModal(driver) {
    state.modal = { type: "payment", driver, amount: driver.debt && driver.debt.pendiente > 0 ? String(driver.debt.pendiente) : "", metodo: "tienda", nota: "" };
    render();
  }

  async function submitPayment() {
    const m = state.modal; if (!m || m.type !== "payment" || state.busy) return;
    const ai = root.querySelector("[data-pay-amount]"); if (ai) m.amount = ai.value;
    const ni = root.querySelector("[data-pay-nota]"); if (ni) m.nota = ni.value;
    const amt = parseInt(String(m.amount || "").replace(/[^\d]/g, ""), 10);
    if (!amt || amt <= 0) { modalError("Escribe un importe válido."); return; }
    state.busy = "payment"; m.error = ""; render();
    try {
      const r = await api("/payment", { method: "POST", body: { user_id: m.driver.id, amount: amt, metodo: m.metodo, nota: m.nota || "" } });
      state.busy = ""; state.modal = null; showToast(r.message || "Pago registrado."); await loadOverview(true);
    } catch (e) { state.busy = ""; modalError(e.message); }
  }

  async function saveTariffs() {
    if (!state.tariffsDraft || state.busy) return;
    state.busy = "tariffs"; render();
    try {
      const r = await api("/tariffs", { method: "POST", body: state.tariffsDraft });
      state.data.tariffs = r.tariffs; state.tariffsDraft = JSON.parse(JSON.stringify(r.tariffs));
      state.busy = ""; showToast(r.message || "Tarifas guardadas."); render();
    } catch (e) { state.busy = ""; showError(e.message); }
  }

  const CONN = {
    en_carrera: { cls: "is-ride", label: "En carrera" },
    en_linea: { cls: "is-on", label: "En línea" },
    desconectado: { cls: "is-off", label: "Desconectado" },
    por_aprobar: { cls: "is-pend", label: "Por aprobar" },
    bloqueado: { cls: "is-block", label: "Bloqueado" },
    rechazado: { cls: "is-block", label: "Rechazado" },
  };
  function connOf(d) { return CONN[d.conn] || CONN.desconectado; }
  function connDot(d) { return '<span class="pa-dot pa-cdot ' + connOf(d).cls + '"></span>'; }
  function connLine(d) {
    const c = connOf(d);
    const bits = ['<span class="pa-conn ' + c.cls + '">' + connDot(d) + esc(d.connLabel || c.label) + (d.connHow ? " · " + esc(d.connHow) : "") + "</span>"];
    bits.push('<span class="pa-conn-seen">' + esc(d.lastSeen ? d.lastSeenAgo : "Nunca abrió la app") + "</span>");
    return '<div class="pa-conn-line">' + bits.join('<span class="pa-conn-sep">·</span>') + "</div>";
  }
  function debtTag(d) {
    if (!d.debt || !(d.debt.pendiente > 0)) return "";
    return '<span class="pa-tag pa-tag-debt">Debe ' + cup(d.debt.pendiente) + (d.debt.alTope ? " · tope" : "") + "</span>";
  }
  function statusTag(d) {
    const c = connOf(d);
    return '<span class="pa-st pa-cst ' + c.cls + '"><i></i>' + esc(d.connLabel || c.label) + "</span>";
  }

  function rideStatus(r) {
    const lbl = String(r.statusLabel || (r.messengerId ? "Aceptada" : "Sin asignar"));
    const l = lbl.toLowerCase();
    let cls = "is-ok";
    if (r.messengerId === 0) cls = "is-wait";
    else if (/curso|camino|recog|recogid|entrega|ruta/.test(l)) cls = "is-run";
    return '<span class="pa-st ' + cls + '"><i></i>' + esc(lbl) + "</span>";
  }

  const CONN_ORDER = { en_carrera: 0, en_linea: 1, desconectado: 2, por_aprobar: 3, bloqueado: 4, rechazado: 5 };
  function byConn(a, b) {
    const oa = CONN_ORDER[a.conn] ?? 9, ob = CONN_ORDER[b.conn] ?? 9;
    if (oa !== ob) return oa - ob;
    return (b.lastSeen || 0) - (a.lastSeen || 0) || String(a.name).localeCompare(String(b.name));
  }

  function renderEnVivo() {
    const d = state.data, s = d.summary;
    const open = state.liveDriversOpen;
    const online = d.drivers.filter((x) => x.conn === "en_linea");
    const riding = d.drivers.filter((x) => x.conn === "en_carrera");
    const liveNow = online.length + riding.length;
    const registered = s.registered ?? d.drivers.length;
    const drivers = (state.showAllLiveDrivers ? d.drivers.slice() : online.slice()).sort(byConn);
    let h = '<div class="pa-kpis" role="group" aria-label="Resumen">';
    h += '<button class="pa-kpi" data-go-online="1"><span class="pa-kpi-val">' + (s.onlineNow ?? online.length) + '</span><span class="pa-kpi-lbl">En línea</span><span class="pa-kpi-sub">de ' + registered + ' registrados</span></button>';
    h += '<button class="pa-kpi ' + (s.pendingApprovals > 0 ? "is-alert" : "") + '" data-go="choferes"><span class="pa-kpi-val">' + s.pendingApprovals + '</span><span class="pa-kpi-lbl">Por aprobar</span><span class="pa-kpi-sub">&nbsp;</span></button>';
    h += '<button class="pa-kpi" data-go="envivo"><span class="pa-kpi-val">' + s.activeRides + '</span><span class="pa-kpi-lbl">Activas</span><span class="pa-kpi-sub">&nbsp;</span></button></div>';
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Carreras</h2><span class="pa-sec-sub">' + d.rides.length + " ahora</span></div>";
    if (d.rides.length === 0) {
      h += '<div class="pa-empty">No hay carreras pendientes ni en curso en este momento.</div>';
    } else {
      h += d.rides.map((r) => {
        const assigned = !!r.messengerId;
        const l2 = [];
        if (r.clientName || r.clientPhone) l2.push('<span class="pa-ride-who">' + esc(r.clientName || "Cliente") + "</span>" + (r.clientPhone ? " · " + esc(r.clientPhone) : ""));
        if (assigned && r.messengerName) l2.push("Chofer " + '<span class="pa-ride-who">' + esc(r.messengerName) + "</span>");
        if (r.createdAt) l2.push(esc(r.createdAt));
        const price = r.feeCup > 0 ? '<div class="pa-ride-price">' + String(Math.round(Number(r.feeCup))).replace(/\B(?=(\d{3})+(?!\d))/g, ".") + ' <small>CUP</small></div>' : "";
        return '<div class="pa-card pa-ride">' +
          '<div class="pa-row"><div class="pa-ride-title">#' + esc(r.number) + (r.zone ? " · " + esc(r.zone) : "") + "</div>" + rideStatus(r) + "</div>" +
          price +
          (r.address ? '<div class="pa-ride-line">' + esc(r.address) + "</div>" : "") +
          (l2.length ? '<div class="pa-ride-line pa-ride-line2">' + l2.join(" · ") + "</div>" : "") +
          '<div class="pa-ride-actions"><button class="pa-btn pa-btn-sm ' + (assigned ? "pa-btn-outline" : "pa-btn-primary") + '" data-reassign="' + r.id + '">' + (assigned ? "Reasignar" : "Asignar") + '</button><button class="pa-btn pa-btn-sm pa-btn-text" data-cancel-ride="' + r.id + '">Cancelar</button></div></div>';
      }).join("");
    }
    h += "</section>";
    h += '<section class="pa-section"><button type="button" class="pa-disclosure ' + (open ? "is-open" : "") + '" data-toggle-live-open="1" aria-expanded="' + (open ? "true" : "false") + '"><span class="pa-dot pa-cdot ' + (online.length > 0 ? "is-on" : "is-off") + '"></span><span class="pa-disclosure-lbl">Choferes en línea</span><span class="pa-disclosure-count">' + online.length + '</span><svg class="pa-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>';
    if (open) {
      h += '<div class="pa-disclosure-body"><div class="pa-sec-head pa-disclosure-tools"><span class="pa-sec-sub">' + (state.showAllLiveDrivers ? registered + " registrados" : "Con la app abierta en los últimos 15 min") + '</span><button class="pa-pill-btn pa-pill-sm" data-toggle-live-drivers="1">' + (state.showAllLiveDrivers ? "Solo en línea" : "Ver todos (" + registered + ")") + "</button></div>";
      if (drivers.length === 0) {
        h += '<div class="pa-empty">Ningún chofer tiene la app abierta ahora mismo.</div>';
      } else {
        h += '<div class="pa-list">' + drivers.map((dr) => {
          return '<div class="pa-list-row pa-card-tap" data-open-driver="' + dr.id + '">' + connDot(dr) + '<div class="pa-col"><div class="pa-name">' + esc(dr.name) + '</div>' + connLine(dr) + '<div class="pa-meta">' + esc(dr.vehicle.label) + (dr.availableUntil && dr.conn === "en_linea" ? " · hasta " + esc(dr.availableUntil) : "") + "</div></div>" + debtTag(dr) + '<svg class="pa-chev pa-chev-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></div>';
        }).join("") + "</div>";
      }
      h += "</div>";
    }
    return h + "</section>";
  }

  function renderChoferes() {
    const all = state.data.drivers;
    const pending = all.filter((x) => x.status === "pendiente");
    const q = state.driverSearch.trim().toLowerCase();
    const matchFilter = (x, f) => {
      if (f === "todos") return true;
      if (f === "en_linea") return x.conn === "en_linea";
      if (f === "en_carrera") return x.conn === "en_carrera";
      if (f === "con_saldo") return x.debt && x.debt.pendiente > 0;
      if (f === "desconectados") return x.conn === "desconectado";
      if (f === "por_aprobar") return x.conn === "por_aprobar";
      if (f === "bloqueados") return x.conn === "bloqueado" || x.conn === "rechazado";
      return x.status === f;
    };
    const filtered = all.filter((x) => {
      if (!matchFilter(x, state.driverFilter)) return false;
      if (!q) return true;
      return (x.name + " " + x.phone + " " + x.vehicle.label).toLowerCase().includes(q);
    });
    const cnt = (f) => all.filter((x) => matchFilter(x, f)).length;
    let h = "";
    if (pending.length > 0) {
      h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Solicitudes por aprobar (' + pending.length + ")</h2></div>";
      h += pending.map((dr) => {
        const av = dr.avatar ? '<img src="' + esc(dr.avatar) + '" alt="">' : esc(initials(dr.name));
        return '<div class="pa-card is-urgent"><div class="pa-row pa-card-tap" data-open-driver="' + dr.id + '"><div class="pa-row-start"><div class="pa-avatar">' + av + '</div><div class="pa-col"><div class="pa-name">' + esc(dr.name) + '</div><div class="pa-meta">' + esc(dr.vehicle.label) + (dr.phone ? " · " + esc(dr.phone) : "") + '</div></div></div><span class="pa-tag pa-tag-warn">Revisar</span></div>' +
          (dr.botNote ? '<div class="pa-meta-wrap">Nota: ' + esc(dr.botNote) + "</div>" : "") +
          '<div class="pa-actions"><button class="pa-btn pa-btn-yellow" data-driver-act="approve" data-driver-id="' + dr.id + '">Aprobar</button><button class="pa-btn pa-btn-danger" data-driver-act="reject" data-driver-id="' + dr.id + '">Rechazar</button><button class="pa-btn pa-btn-ghost" data-open-driver="' + dr.id + '">Ver ficha y fotos</button></div></div>';
      }).join("") + "</section>";
    }
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Todos los choferes</h2><span class="pa-sec-sub">Toca uno para ver su ficha</span></div>';
    h += '<input class="pa-search" type="search" placeholder="Buscar por nombre, móvil o vehículo…" value="' + esc(state.driverSearch) + '" data-driver-search="1">';
    h += '<div class="pa-chips">' + [["todos", "Todos"], ["en_linea", "En línea"], ["en_carrera", "En carrera"], ["con_saldo", "Con saldo"], ["desconectados", "Desconectados"], ["por_aprobar", "Por aprobar"], ["bloqueados", "Bloqueados"]].map(([k, l]) => [k, l + " (" + cnt(k) + ")"]).map(([k, lbl]) => '<button class="pa-chip ' + (state.driverFilter === k ? "is-active" : "") + '" data-driver-filter="' + k + '">' + lbl + "</button>").join("") + "</div>";
    if (filtered.length === 0) {
      h += '<div class="pa-empty">No hay choferes con ese filtro.</div>';
    } else {
      const h_rows = filtered.map((dr) => {
        const av = dr.avatar ? '<img src="' + esc(dr.avatar) + '" alt="">' : esc(initials(dr.name));
        return '<div class="pa-list-row pa-card-tap" data-open-driver="' + dr.id + '"><div class="pa-avatar">' + av + '</div><div class="pa-col"><div class="pa-name">' + esc(dr.name) + '</div><div class="pa-meta">' + esc(dr.vehicle.label) + (dr.phone ? " · " + esc(dr.phone) : "") + "</div>" + connLine(dr) + '<div class="pa-conn-extra">' + (dr.pushActive ? '<span class="pa-push-on">🔔 Puede recibir avisos</span>' : '<span class="pa-push-off">Sin push</span>') + debtTag(dr) + "</div></div>" + '<svg class="pa-chev pa-chev-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></div>';
      }).join("");
      h += '<div class="pa-list">' + h_rows + "</div>";
    }
    return h + "</section>";
  }

  function money(n) { const v = Number(n || 0); const t = Math.abs(v - Math.round(v)) < 0.005 ? String(Math.round(v)) : v.toFixed(2); const parts = t.split("."); parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, "."); return parts.join(",") + " CUP"; }

  function renderSmsCaja() {
    const sms = state.data.sms;
    if (!sms) return "";
    const pend = sms.pending || [], applied = sms.applied || [];
    if (!pend.length && !applied.length) return "";
    const drivers = state.data.drivers.filter((x) => x.isMessenger || (x.debt && x.debt.pendiente > 0)).slice().sort((a, b) => ((b.debt.pendiente > 0) - (a.debt.pendiente > 0)) || String(a.name).localeCompare(String(b.name)));
    let h = '<section class="pa-section pa-sms"><div class="pa-sec-head"><h2 class="pa-sec-title">SMS Transfermóvil por confirmar</h2><span class="pa-sec-sub">' + pend.length + " pendiente" + (pend.length === 1 ? "" : "s") + "</span></div>";
    if (!pend.length) {
      h += '<div class="pa-empty pa-sms-none">No hay transferencias SMS por confirmar.</div>';
    } else {
      h += '<div class="pa-list">' + pend.map((x) => {
        const pick = state.smsPick[x.id] !== undefined ? Number(state.smsPick[x.id]) : Number(x.suggestedId || 0);
        const opts = '<option value="0">— Elegir chofer —</option>' + drivers.map((dr) => '<option value="' + dr.id + '" ' + (pick === dr.id ? "selected" : "") + ">" + esc(dr.name) + (dr.debt.pendiente > 0 ? " · debe " + cup(dr.debt.pendiente) : "") + "</option>").join("");
        return '<div class="pa-list-row pa-sms-row"><div class="pa-row"><div class="pa-col"><div class="pa-name">' + money(x.amount) + (x.currency && x.currency !== "CUP" ? " " + esc(x.currency) : "") + '</div><div class="pa-meta">' + (x.senderLast4 ? "Móvil ····" + esc(x.senderLast4) + " · " : "") + "Tx " + esc(x.tx) + (x.smsDate ? " · " + esc(x.smsDate) : "") + "</div></div></div>" +
          (x.reason ? '<div class="pa-sms-reason">' + esc(x.reason) + "</div>" : "") +
          '<select class="pa-input pa-sms-select" data-sms-pick="' + esc(x.id) + '" aria-label="Chofer que pagó">' + opts + "</select>" +
          '<div class="pa-actions pa-actions-slim"><button class="pa-btn pa-btn-sm pa-btn-primary" data-sms-confirm="' + esc(x.id) + '"' + busyAttr("sms") + '>' + busyLabel("sms", "Confirmar", "Guardando…") + '</button><button class="pa-btn pa-btn-sm pa-btn-text" data-sms-discard="' + esc(x.id) + '"' + busyAttr("sms") + ">Descartar</button></div></div>";
      }).join("") + "</div>";
    }
    if (applied.length) {
      h += '<div class="pa-sms-hist-title">Últimos cobros por SMS aplicados</div><div class="pa-list">' + applied.map((x) => '<div class="pa-list-row"><div class="pa-col"><div class="pa-name">' + esc(x.driverName || "Chofer") + '</div><div class="pa-meta">' + (x.status === "matched_auto" ? "Automático" : "Confirmado a mano") + " · Tx " + esc(x.tx) + " · " + esc(x.date) + '</div></div><span class="pa-amt-ok">+ ' + money(x.amount) + "</span></div>").join("") + "</div>";
    }
    return h + "</section>";
  }

  function renderSmsTarifas() {
    const sms = state.data.sms || {};
    const t = state.smsTest;
    let h = '<section class="pa-section pa-sms-cfg"><div class="pa-sec-head"><h2 class="pa-sec-title">Cobros automáticos por SMS (Transfermóvil)</h2></div><div class="pa-card">';
    h += '<div class="pa-meta-wrap" style="margin-bottom:12px">El móvil que recibe los SMS de PAGOxMOVIL los reenvía aquí (MacroDroid). Si el móvil coincide con un chofer que tiene saldo pendiente, el pago se registra solo en Caja; si no, queda en Caja para confirmarlo con 1 toque.</div>';
    h += '<div class="pa-field"><label>URL del webhook</label><div class="pa-copy-row"><code class="pa-copy-val">' + esc(sms.webhookUrl || "") + '</code><button type="button" class="pa-btn pa-btn-sm pa-btn-outline" data-sms-copy-url="1">Copiar</button></div></div>';
    h += '<div class="pa-field"><label>Clave secreta (cabecera X-Palla-SMS-Secret)</label><div class="pa-copy-row"><code class="pa-copy-val">' + esc(state.smsSecret ? state.smsSecret : (sms.secretMask || "••••••••")) + '</code><button type="button" class="pa-btn pa-btn-sm pa-btn-outline" data-sms-copy-secret="1">Copiar clave</button></div></div>';
    h += '<div class="pa-actions pa-actions-slim"><button type="button" class="pa-btn pa-btn-sm pa-btn-text" data-sms-regen="1">Regenerar clave</button><button type="button" class="pa-btn pa-btn-sm pa-btn-outline" data-sms-test="1"' + busyAttr("smstest") + '>' + busyLabel("smstest", "Probar con SMS de ejemplo", "Probando…") + "</button></div>";
    h += '<div class="pa-meta" style="margin-top:8px">' + (sms.lastAt ? "Último SMS recibido: " + esc(sms.lastAt) : "Todavía no ha llegado ningún SMS.") + "</div>";
    if (t) {
      const st = { matched_auto: "Se registraría solo", pending_review: "Quedaría por confirmar en Caja", duplicate: "Duplicado: no se repetiría", no_leido: "No se pudo leer" }[t.decision.status] || t.decision.status;
      h += '<div class="pa-sms-test"><div class="pa-name">Prueba (simulación, no guarda nada)</div>' +
        '<div class="pa-meta">Móvil: ' + (t.parsed.senderLast4 ? "····" + esc(t.parsed.senderLast4) : "no leído") + " · Importe: " + money(t.parsed.amount) + (t.parsed.currency && t.parsed.currency !== "CUP" ? " " + esc(t.parsed.currency) : "") + " · Tx: " + esc(t.parsed.tx || "—") + (t.parsed.smsDate ? " · " + esc(t.parsed.smsDate) : "") + "</div>" +
        '<div class="pa-meta">Resultado: <strong>' + esc(st) + "</strong>" + (t.decision.driverName ? " · " + esc(t.decision.driverName) : t.decision.suggestedName ? " · sugerido: " + esc(t.decision.suggestedName) : "") + "</div>" +
        (t.decision.reason ? '<div class="pa-meta">' + esc(t.decision.reason) + "</div>" : "") +
        '<div class="pa-meta pa-sms-masked">Texto que se guardaría: ' + esc(t.parsed.masked) + "</div></div>";
    }
    return h + "</div></section>";
  }

  async function copyText(txt, okMsg) {
    try {
      if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(txt); }
      else { const ta = document.createElement("textarea"); ta.value = txt; ta.setAttribute("readonly", ""); ta.style.position = "fixed"; ta.style.opacity = "0"; document.body.appendChild(ta); ta.select(); document.execCommand("copy"); ta.remove(); }
      showToast(okMsg);
    } catch (e) { showError("No se pudo copiar. Mantén pulsado el texto para copiarlo."); }
  }

  async function smsSecretValue() {
    if (state.smsSecret) return state.smsSecret;
    const r = await api("/sms/secret", { method: "POST", body: {} });
    state.smsSecret = r.secret || "";
    return state.smsSecret;
  }

  async function smsAction(id, kind) {
    if (state.busy) return;
    const body = { id };
    if (kind === "confirm") {
      const sel = root.querySelector('[data-sms-pick="' + id + '"]');
      const uid = sel ? Number(sel.value || 0) : Number(state.smsPick[id] || 0);
      if (!uid) { showError("Elige el chofer que hizo la transferencia."); return; }
      body.user_id = uid;
    } else if (!window.confirm("¿Descartar esta transferencia SMS? No se registrará ningún pago.")) { return; }
    state.busy = "sms"; render();
    try {
      const r = await api("/sms/" + kind, { method: "POST", body });
      state.busy = ""; delete state.smsPick[id]; showToast(r.message || "Listo."); await loadOverview(true);
    } catch (e) { state.busy = ""; showError(e.message); }
  }

  function renderCaja() {
    const d = state.data;
    const withDebt = d.drivers.filter((x) => x.debt.pendiente > 0 || x.debt.acumulado > 0).sort((a, b) => b.debt.pendiente - a.debt.pendiente);
    let h = renderSmsCaja();
    if (CFG.cash) h += '<div data-parte-cash-slot></div>';
    h += '<div class="pa-caja-hero"><div class="pa-caja-hero-lbl">Total pendiente por cobrar a choferes</div><div class="pa-caja-hero-val">' + cup(d.summary.totalDebtCup) + '</div><div class="pa-caja-hero-sub">' + d.summary.debtCount + " chofer" + (d.summary.debtCount === 1 ? "" : "es") + " con saldo pendiente · Tope actual: " + cup(d.tariffs.parteTopeCup) + "</div></div>";
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Deuda con Pa\'llá por chofer</h2></div>';
    if (withDebt.length === 0) {
      h += '<div class="pa-empty">Ningún chofer tiene deuda pendiente ahora mismo.</div>';
    } else {
      h += '<div class="pa-list">' + withDebt.map((dr) => {
        const pct = Math.min(100, Math.round((dr.debt.pendiente / Math.max(1, dr.debt.tope)) * 100));
        return '<div class="pa-list-row pa-debt-row"><div class="pa-row"><div class="pa-col" data-open-driver="' + dr.id + '" style="cursor:pointer"><div class="pa-name">' + esc(dr.name) + '</div><div class="pa-meta">Acumulado: ' + cup(dr.debt.acumulado) + " · Pagado: " + cup(dr.debt.pagado) + '</div></div><div style="text-align:right"><div class="pa-name">' + cup(dr.debt.pendiente) + "</div>" + (dr.debt.alTope ? '<span class="pa-tag pa-tag-err">Al tope</span>' : "") + '</div></div><div class="pa-bar"><div class="pa-bar-fill ' + (dr.debt.alTope ? "is-over" : "") + '" style="width:' + pct + '%"></div></div><div class="pa-actions pa-actions-slim"><button class="pa-btn pa-btn-sm pa-btn-primary" data-open-pay="' + dr.id + '">Registrar pago</button><button class="pa-btn pa-btn-sm pa-btn-text" data-open-driver="' + dr.id + '">Ver ficha</button></div></div>';
      }).join("") + "</div>";
    }
    h += "</section>";
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Pagos recientes</h2><span class="pa-sec-sub">Últimos ' + d.payments.length + "</span></div>";
    if (d.payments.length === 0) {
      h += '<div class="pa-empty">Todavía no hay pagos registrados.</div>';
    } else {
      h += '<div class="pa-list">' + d.payments.map((p) => '<div class="pa-list-row"><div class="pa-col"><div class="pa-name">' + esc(p.driverName) + '</div><div class="pa-meta">' + esc(p.metodoLabel) + (p.nota ? " · " + esc(p.nota) : "") + ' · ' + esc(p.date) + (p.byName ? " · por " + esc(p.byName) : "") + '</div></div><span class="pa-amt-ok">+ ' + cup(p.amount) + "</span></div>").join("") + "</div>";
    }
    return h + "</section>";
  }

  function renderTarifas() {
    const t = state.tariffsDraft; if (!t) return "";
    let h = '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Parte de Pa\'llá (comisión)</h2></div><div class="pa-card">';
    h += '<div class="pa-switch-row"><div><div class="pa-name">Anotar parte de la app</div><div class="pa-meta">Suma la parte de Pa\'llá en cada carrera de mensajería.</div></div><button type="button" class="pa-switch ' + (t.parteOn ? "is-on" : "") + '" data-t-bool="parteOn" aria-label="Anotar parte"></button></div>';
    h += '<div class="pa-switch-row"><div><div class="pa-name">Comisión por carrera activa</div><div class="pa-meta">Aplica el corte cercana / lejana a nuevos pedidos.</div></div><button type="button" class="pa-switch ' + (t.cutOn ? "is-on" : "") + '" data-t-bool="cutOn" aria-label="Comisión activa"></button></div>';
    h += '<div class="pa-grid-3" style="margin-top:12px"><div class="pa-field"><label>Cercana (CUP)</label><input class="pa-input" type="number" min="0" value="' + t.cutCercanaCup + '" data-t-num="cutCercanaCup"></div><div class="pa-field"><label>Lejana (CUP)</label><input class="pa-input" type="number" min="0" value="' + t.cutLejanaCup + '" data-t-num="cutLejanaCup"></div><div class="pa-field"><label>Lejana desde</label><input class="pa-input" type="number" min="500" value="' + t.lejanaDesdeCup + '" data-t-num="lejanaDesdeCup"></div></div></div></section>';
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Tope de deuda y pausa automática</h2></div><div class="pa-card">';
    h += '<div class="pa-switch-row"><div><div class="pa-name">Pausar al superar el tope</div><div class="pa-meta">Frena carreras nuevas hasta registrar un pago.</div></div><button type="button" class="pa-switch ' + (t.partePausa ? "is-on" : "") + '" data-t-bool="partePausa" aria-label="Pausa al tope"></button></div>';
    h += '<div class="pa-grid-2" style="margin-top:12px"><div class="pa-field"><label>Aviso suave (CUP)</label><input class="pa-input" type="number" min="0" value="' + t.parteAvisoCup + '" data-t-num="parteAvisoCup"></div><div class="pa-field"><label>Tope máximo (CUP)</label><input class="pa-input" type="number" min="100" value="' + t.parteTopeCup + '" data-t-num="parteTopeCup"></div></div></div></section>';
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Extras y avisos por WhatsApp</h2></div><div class="pa-card">';
    h += '<div class="pa-grid-2"><div class="pa-field"><label>Ayudante carga (CUP)</label><input class="pa-input" type="number" min="0" value="' + t.ayudanteCup + '" data-t-num="ayudanteCup"></div><div class="pa-field"><label>Tope comida (CUP)</label><input class="pa-input" type="number" min="0" value="' + t.comidaTopeCup + '" data-t-num="comidaTopeCup"></div></div>';
    h += '<div class="pa-field" style="margin-bottom:0"><label>Móvil para avisos admin por WhatsApp (53XXXXXXXX)</label><input class="pa-input" type="text" placeholder="Ej. 5356885368" value="' + esc(t.adminPhones) + '" data-t-str="adminPhones"><div class="pa-meta-wrap">Si lo dejas vacío, usa el móvil de respaldo (' + esc(t.fallbackPhones || "sin configurar") + ").</div></div></div></section>";
    h += '<section class="pa-section"><div class="pa-sec-head"><h2 class="pa-sec-title">Tarifas por vehículo (viajes y envíos)</h2></div><div class="pa-card">';
    h += (t.clases || []).map((c, idx) => '<div class="pa-tarifa-row"><div class="pa-tarifa-name">' + esc(c.nombre) + '</div><div class="pa-grid-3"><div class="pa-field" style="margin:0"><label>Mínimo (CUP)</label><input class="pa-input" type="number" min="50" value="' + c.minimo + '" data-c-idx="' + idx + '" data-c-key="minimo"></div><div class="pa-field" style="margin:0"><label>Km incluidos</label><input class="pa-input" type="number" step="0.5" min="0" value="' + c.kmIncluidos + '" data-c-idx="' + idx + '" data-c-key="kmIncluidos"></div><div class="pa-field" style="margin:0"><label>CUP / km</label><input class="pa-input" type="number" min="0" value="' + c.cupKm + '" data-c-idx="' + idx + '" data-c-key="cupKm"></div></div></div>').join("");
    h += "</div></section>";
    h += renderSmsTarifas();
    h += '<button class="pa-btn pa-btn-primary pa-btn-full" data-save-tariffs="1"' + busyAttr("tariffs") + '>' + busyLabel("tariffs", "Guardar cambios", "Guardando…") + "</button>";
    return h;
  }

  function renderModal() {
    const m = state.modal; if (!m) return "";
    if (m.type === "driver") {
      if (m.loading) return '<div class="pa-backdrop" data-close-modal="1"><div class="pa-sheet"><div class="pa-sheet-head"><h3 class="pa-sheet-title">Ficha del chofer</h3><button class="pa-icon-btn" data-close-modal="1">✕</button></div><div class="pa-sheet-body"><div class="pa-empty">Cargando ficha…</div></div></div></div>';
      const dr = m.detail.driver, hist = m.detail.history || [];
      const actBtns = dr.status === "pendiente"
        ? '<button class="pa-btn pa-btn-yellow" data-driver-act="approve" data-driver-id="' + dr.id + '"' + busyAttr("driver") + '>' + busyLabel("driver", "Aprobar", "Guardando…") + '</button><button class="pa-btn pa-btn-danger" data-driver-act="reject" data-driver-id="' + dr.id + '"' + busyAttr("driver") + '>Rechazar</button>'
        : (dr.status === "activo" ? '<button class="pa-btn pa-btn-danger" data-driver-act="pause" data-driver-id="' + dr.id + '"' + busyAttr("driver") + '>' + busyLabel("driver", "Pausar chofer", "Guardando…") + "</button>" : '<button class="pa-btn pa-btn-yellow" data-driver-act="activate" data-driver-id="' + dr.id + '"' + busyAttr("driver") + '>' + busyLabel("driver", "Activar chofer", "Guardando…") + "</button>");
      const photosHtml = (dr.vehicle.photos && dr.vehicle.photos.length > 0)
        ? '<div class="pa-photos">' + dr.vehicle.photos.map((ph) => '<button type="button" class="pa-photo-card" data-lightbox-url="' + esc(ph.url) + '" data-lightbox-cap="' + esc(ph.label) + '"><img src="' + esc(ph.url) + '" alt="' + esc(ph.label) + '" loading="lazy"><div class="pa-photo-cap">' + esc(ph.label) + "</div></button>").join("") + "</div>"
        : '<div class="pa-meta-wrap">Este chofer todavía no ha subido fotos del vehículo.</div>';
      const histHtml = hist.length === 0 ? '<div class="pa-meta">Sin carreras registradas todavía.</div>' : hist.map((r) => '<div style="padding:8px 0;border-bottom:1px solid var(--cv-crema)"><div class="pa-row"><strong>#' + esc(r.number) + " · " + esc(r.zone) + '</strong><span class="pa-tag pa-tag-muted">' + esc(r.statusLabel) + '</span></div><div class="pa-meta">' + esc(r.createdAt) + (r.feeCup ? " · Mensajería " + cup(r.feeCup) : "") + (r.cutCup ? " · Parte " + cup(r.cutCup) : "") + "</div></div>").join("");
      return '<div class="pa-backdrop" data-close-modal="1"><div class="pa-sheet"><div class="pa-sheet-head"><h3 class="pa-sheet-title">' + esc(dr.name) + '</h3><button class="pa-icon-btn" data-close-modal="1" aria-label="Cerrar">✕</button></div><div class="pa-sheet-body">' +
        '<div class="pa-card"><div class="pa-row"><div><div class="pa-meta">Móvil: <strong>' + esc(dr.phone || "Sin móvil registrado") + '</strong></div><div class="pa-meta">Vehículo: <strong>' + esc(dr.vehicle.label) + "</strong>" + (dr.vehicle.chapa ? " · Chapa " + esc(dr.vehicle.chapa) : "") + "</div>" + connLine(dr) + '<div class="pa-conn-extra">' + (dr.pushActive ? '<span class="pa-push-on">🔔 Puede recibir avisos</span>' : '<span class="pa-push-off">Sin push</span>') + debtTag(dr) + "</div>" + (dr.lastSeen ? '<div class="pa-meta">Última conexión: ' + esc(dr.lastSeenAgo) + "</div>" : "") + "</div>" + statusTag(dr) + '</div><div class="pa-actions">' + actBtns + '<button class="pa-btn pa-btn-ghost" data-open-pay="' + dr.id + '">Registrar pago</button></div>' + modalErrorHtml() + "</div>" +
        '<div class="pa-card"><div class="pa-row"><div><div class="pa-name">Deuda con Pa\'llá</div><div class="pa-meta">Acumulado: ' + cup(dr.debt.acumulado) + " · Pagado: " + cup(dr.debt.pagado) + '</div></div><div class="pa-name">' + cup(dr.debt.pendiente) + "</div></div></div>" +
        '<div class="pa-card"><div class="pa-name">Fotos del vehículo y registro</div>' + photosHtml + "</div>" +
        '<div class="pa-card"><div class="pa-name" style="margin-bottom:8px">Carreras recientes (' + hist.length + ")</div>" + histHtml + "</div></div></div></div>";
    }
    if (m.type === "reassign") {
      const activeDrivers = state.data.drivers.filter((x) => x.status === "activo" && x.isMessenger);
      const opts = activeDrivers.map((dr) => '<option value="' + dr.id + '" ' + (Number(m.selectedId) === dr.id ? "selected" : "") + ">" + (dr.conn === "en_linea" ? "🟢 " : dr.conn === "en_carrera" ? "🔵 " : "") + esc(dr.name) + (dr.connLabel ? " · " + dr.connLabel : "") + " (" + esc(dr.vehicle.label) + ")</option>").join("");
      return '<div class="pa-backdrop" data-close-modal="1"><div class="pa-sheet"><div class="pa-sheet-head"><h3 class="pa-sheet-title">Reasignar pedido #' + esc(m.ride.number) + '</h3><button class="pa-icon-btn" data-close-modal="1">✕</button></div><div class="pa-sheet-body"><div class="pa-meta" style="margin-bottom:12px">' + esc(m.ride.zone) + " · " + esc(m.ride.address) + '</div><div class="pa-field"><label>Elige el chofer</label><select class="pa-input" data-reassign-select="1"><option value="0">— Seleccionar chofer —</option>' + opts + '</select></div><button class="pa-btn pa-btn-primary pa-btn-full" data-confirm-reassign="' + m.ride.id + '"' + busyAttr("reassign") + '>' + busyLabel("reassign", "Confirmar asignación", "Asignando…") + "</button>" + modalErrorHtml() + '</div></div></div>';
    }
    if (m.type === "cancel") {
      return '<div class="pa-backdrop" data-close-modal="1"><div class="pa-sheet"><div class="pa-sheet-head"><h3 class="pa-sheet-title">Cancelar pedido #' + esc(m.ride.number) + '</h3><button class="pa-icon-btn" data-close-modal="1">✕</button></div><div class="pa-sheet-body"><div class="pa-meta" style="margin-bottom:12px">Esta acción cancela la carrera y la quita de la lista activa.</div><div class="pa-field"><label>Motivo (opcional)</label><input class="pa-input" type="text" placeholder="Ej. Cliente canceló" value="' + esc(m.reason) + '" data-cancel-reason="1"></div><div class="pa-actions"><button class="pa-btn pa-btn-danger-solid pa-btn-full" data-confirm-cancel="' + m.ride.id + '"' + busyAttr("cancel") + '>' + busyLabel("cancel", "Sí, cancelar carrera", "Cancelando…") + "</button></div>" + modalErrorHtml() + '</div></div></div>';
    }
    if (m.type === "payment") {
      const metChips = [["tienda", "En la tienda"], ["transferencia", "Transferencia"], ["mensajeria", "En mensajería"]].map(([k, lbl]) => '<button type="button" class="pa-chip ' + (m.metodo === k ? "is-active" : "") + '" data-pay-metodo="' + k + '">' + lbl + "</button>").join("");
      return '<div class="pa-backdrop" data-close-modal="1"><div class="pa-sheet"><div class="pa-sheet-head"><h3 class="pa-sheet-title">Registrar pago · ' + esc(m.driver.name) + '</h3><button class="pa-icon-btn" data-close-modal="1">✕</button></div><div class="pa-sheet-body"><div class="pa-meta" style="margin-bottom:12px">Saldo pendiente actual: <strong>' + cup(m.driver.debt.pendiente) + '</strong></div><div class="pa-field"><label>Importe pagado (CUP)</label><input class="pa-input" type="number" min="1" placeholder="Ej. 1500" value="' + esc(m.amount) + '" data-pay-amount="1"></div><div class="pa-field"><label>Forma de pago</label><div class="pa-chips" style="margin-bottom:0">' + metChips + '</div></div><div class="pa-field"><label>Nota (opcional)</label><input class="pa-input" type="text" placeholder="Ej. Pago completo de la semana" value="' + esc(m.nota) + '" data-pay-nota="1"></div><button class="pa-btn pa-btn-primary pa-btn-full" data-confirm-pay="1"' + busyAttr("payment") + '>' + busyLabel("payment", "Guardar pago", "Guardando…") + "</button>" + modalErrorHtml() + '</div></div></div>';
    }
    return "";
  }

  function render() {
    if (state.loading && !state.data) { root.innerHTML = '<div class="pa-loading">Cargando panel de Pa\'llá…</div>'; return; }
    const d = state.data, pendingCount = d ? d.summary.pendingApprovals : 0, pushOn = d && d.push && d.push.subscribed;
    const tabs = [
      { id: "envivo", label: "En vivo", icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round"><circle cx="12" cy="12" r="2.2"/><path d="M7.8 7.8a6 6 0 0 0 0 8.4M16.2 7.8a6 6 0 0 1 0 8.4M4.9 4.9a10 10 0 0 0 0 14.2M19.1 4.9a10 10 0 0 1 0 14.2"/></svg>' },
      { id: "choferes", label: "Choferes", badge: pendingCount, icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 16v-3.2c0-.6.1-1.1.3-1.6l1.3-3.4A2 2 0 0 1 8.5 6.5h7a2 2 0 0 1 1.9 1.3l1.3 3.4c.2.5.3 1 .3 1.6V16"/><path d="M3.5 12.5h17V18a1 1 0 0 1-1 1h-1.5a1 1 0 0 1-1-1v-1h-10v1a1 1 0 0 1-1 1H4.5a1 1 0 0 1-1-1z"/><path d="M6.5 14.8h1.5M16 14.8h1.5"/></svg>' },
      { id: "caja", label: "Caja", icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5A2.5 2.5 0 0 1 5.5 6H18a2 2 0 0 1 2 2v1"/><rect x="3" y="8" width="18" height="11" rx="2.5"/><path d="M16 13.5h5v-3h-5a1.5 1.5 0 0 0 0 3z"/></svg>' },
      { id: "tarifas", label: "Tarifas", icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 12.5V5a1.5 1.5 0 0 1 1.5-1.5h7.5a1.5 1.5 0 0 1 1.06.44l6.5 6.5a1.5 1.5 0 0 1 0 2.12l-7.44 7.44a1.5 1.5 0 0 1-2.12 0l-6.5-6.5a1.5 1.5 0 0 1-.5-1z"/><circle cx="8" cy="8" r="1.4"/></svg>' },
    ];
    let body = "";
    if (d) {
      if (state.tab === "envivo") body = renderEnVivo();
      else if (state.tab === "choferes") body = renderChoferes();
      else if (state.tab === "caja") body = renderCaja();
      else if (state.tab === "tarifas") body = renderTarifas();
    }
    const navBtns = tabs.map((tb) => '<button type="button" class="pa-nav-btn ' + (state.tab === tb.id ? "is-active" : "") + '" data-tab="' + tb.id + '">' + tb.icon + "<span>" + tb.label + "</span>" + (tb.badge > 0 ? '<span class="pa-nav-badge">' + tb.badge + "</span>" : "") + "</button>").join("");
    const lb = state.lightbox ? '<div class="pa-lightbox" data-close-lightbox="1"><img src="' + esc(state.lightbox.url) + '" alt="' + esc(state.lightbox.cap) + '"><div class="pa-lightbox-cap">' + esc(state.lightbox.cap) + " · Toca para cerrar</div></div>" : "";
    const toast = state.toast ? '<div class="pa-toast ' + (state.toastKind === "err" ? "is-err" : "is-ok") + '" role="' + (state.toastKind === "err" ? "alert" : "status") + '">' + (state.toastKind === "err" ? "⚠️ " : "✓ ") + esc(state.toast) + "</div>" : "";
    root.innerHTML = '<div class="pa-app"><header class="pa-header"><div class="pa-brand"><span class="pa-brand-mark">Pa\'llá</span><span class="pa-brand-title">Admin</span></div><div class="pa-header-actions"><button type="button" class="pa-icon-btn pa-bell ' + (pushOn ? "is-on" : "") + '" data-activate-push="1" aria-label="' + (pushOn ? "Avisos activos" : "Activar avisos") + '" title="' + (pushOn ? "Avisos activos" : "Activar avisos") + '"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>' + (pushOn ? '<span class="pa-bell-dot"></span>' : "") + '</button><button type="button" class="pa-icon-btn ' + (state.refreshing ? "is-spin" : "") + '" data-refresh="1" aria-label="Actualizar"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-2.64-6.36L21 8"/><path d="M21 3v5h-5"/></svg></button><a class="pa-salir" href="' + esc(CFG.logoutUrl || "/palla/admin/") + '" title="Salir del panel">Salir</a></div></header><nav class="pa-nav" aria-label="Navegación principal"><div class="pa-nav-head"><span class="pa-brand-mark">Pa\'llá</span><span class="pa-brand-title">Panel Admin</span></div>' + navBtns + '<a class="pa-salir pa-salir-nav" href="' + esc(CFG.logoutUrl || "/palla/admin/") + '">Salir</a></nav><main class="pa-main">' + body + "</main></div>" + renderModal() + lb + toast;
    mountCashPanel();
  }

  function mountCashPanel() {
    const slot = root.querySelector("[data-parte-cash-slot]");
    if (!slot || !window.CVDPallaCash) return;
    if (!cashPanel) {
      cashPanel = window.CVDPallaCash.create({
        admin: true,
        request: (opts) => api("/parte-cash", opts),
        onChange: () => { if (!state.refreshing) loadOverview(true); },
      });
    }
    slot.append(cashPanel.element);
  }

  root.addEventListener("click", (ev) => {
    const el = ev.target.closest("[data-tab],[data-go],[data-refresh],[data-activate-push],[data-toggle-live-drivers],[data-toggle-live-open],[data-driver-filter],[data-open-driver],[data-driver-act],[data-reassign],[data-confirm-reassign],[data-cancel-ride],[data-confirm-cancel],[data-open-pay],[data-pay-metodo],[data-confirm-pay],[data-t-bool],[data-save-tariffs],[data-close-modal],[data-lightbox-url],[data-close-lightbox],[data-go-online],[data-sms-confirm],[data-sms-discard],[data-sms-copy-url],[data-sms-copy-secret],[data-sms-regen],[data-sms-test]");
    if (!el) return;
    if (el.dataset.closeLightbox) { state.lightbox = null; render(); return; }
    if (el.dataset.lightboxUrl) { state.lightbox = { url: el.dataset.lightboxUrl, cap: el.dataset.lightboxCap || "Foto" }; render(); return; }
    if (el.dataset.closeModal && (ev.target === el || el.tagName === "BUTTON")) { if (state.busy && state.busy !== "tariffs") return; state.modal = null; render(); return; }
    if (el.dataset.tab) { state.tab = el.dataset.tab; location.hash = "#" + state.tab; render(); return; }
    if (el.dataset.go) { state.tab = el.dataset.go; location.hash = "#" + state.tab; render(); return; }
    if (el.dataset.refresh) { loadOverview(true); if (cashPanel && cashPanel.element.isConnected) cashPanel.refresh(); return; }
    if (el.dataset.goOnline) { state.tab = "choferes"; state.driverFilter = "en_linea"; location.hash = "#choferes"; render(); window.scrollTo(0, 0); return; }
    if (el.dataset.smsConfirm) { smsAction(el.dataset.smsConfirm, "confirm"); return; }
    if (el.dataset.smsDiscard) { smsAction(el.dataset.smsDiscard, "discard"); return; }
    if (el.dataset.smsCopyUrl) { copyText((state.data.sms && state.data.sms.webhookUrl) || "", "URL del webhook copiada."); return; }
    if (el.dataset.smsCopySecret) { smsSecretValue().then((v) => copyText(v, "Clave copiada. Pégala en MacroDroid.")).catch((e) => showError(e.message)); return; }
    if (el.dataset.smsRegen) {
      if (!window.confirm("¿Regenerar la clave? El móvil que reenvía los SMS dejará de funcionar hasta que pongas la clave nueva.")) return;
      api("/sms/secret", { method: "POST", body: { regenerate: true } }).then((r) => { state.smsSecret = r.secret || ""; showToast("Clave nueva creada. Cópiala y pégala en MacroDroid."); loadOverview(true); }).catch((e) => showError(e.message));
      return;
    }
    if (el.dataset.smsTest) {
      if (state.busy) return;
      state.busy = "smstest"; render();
      api("/sms/test", { method: "POST", body: {} }).then((r) => { state.busy = ""; state.smsTest = r; render(); }).catch((e) => { state.busy = ""; showError(e.message); });
      return;
    }
    if (el.dataset.activatePush) { activatePush(); return; }
    if (el.dataset.toggleLiveDrivers) { state.showAllLiveDrivers = !state.showAllLiveDrivers; render(); return; }
    if (el.dataset.toggleLiveOpen) { state.liveDriversOpen = !state.liveDriversOpen; render(); return; }
    if (el.dataset.driverFilter) { state.driverFilter = el.dataset.driverFilter; render(); return; }
    if (el.dataset.driverAct) {
      const id = Number(el.dataset.driverId), act = el.dataset.driverAct;
      if ((act === "reject" || act === "pause") && !window.confirm("¿Seguro que quieres " + (act === "reject" ? "rechazar esta solicitud" : "pausar a este chofer") + "?")) return;
      runDriverAction(id, act); return;
    }
    if (el.dataset.openPay) { const dr = state.data.drivers.find((x) => x.id === Number(el.dataset.openPay)); if (dr) openPaymentModal(dr); return; }
    if (el.dataset.payMetodo && state.modal && state.modal.type === "payment") { state.modal.metodo = el.dataset.payMetodo; render(); return; }
    if (el.dataset.confirmPay) { submitPayment(); return; }
    if (el.dataset.openDriver) { openDriverSheet(Number(el.dataset.openDriver)); return; }
    if (el.dataset.reassign) { const ride = state.data.rides.find((x) => x.id === Number(el.dataset.reassign)); if (ride) { state.modal = { type: "reassign", ride, selectedId: ride.messengerId || 0 }; render(); } return; }
    if (el.dataset.confirmReassign && state.modal && state.modal.type === "reassign") { submitReassign(Number(el.dataset.confirmReassign), Number(state.modal.selectedId)); return; }
    if (el.dataset.cancelRide) { const ride = state.data.rides.find((x) => x.id === Number(el.dataset.cancelRide)); if (ride) { state.modal = { type: "cancel", ride, reason: "" }; render(); } return; }
    if (el.dataset.confirmCancel && state.modal && state.modal.type === "cancel") { submitCancel(Number(el.dataset.confirmCancel), state.modal.reason || ""); return; }
    if (el.dataset.tBool && state.tariffsDraft) { state.tariffsDraft[el.dataset.tBool] = !state.tariffsDraft[el.dataset.tBool]; render(); return; }
    if (el.dataset.saveTariffs) { if (window.confirm("¿Guardar los cambios de tarifas y comisiones?")) saveTariffs(); return; }
  });

  root.addEventListener("input", (ev) => {
    const el = ev.target;
    if (el.dataset.driverSearch) { state.driverSearch = el.value; render(); const inp = root.querySelector("[data-driver-search]"); if (inp) { inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length); } return; }
    if (el.dataset.cancelReason && state.modal) { state.modal.reason = el.value; return; }
    if (el.dataset.payAmount && state.modal) { state.modal.amount = el.value; return; }
    if (el.dataset.payNota && state.modal) { state.modal.nota = el.value; return; }
    if (el.dataset.tNum && state.tariffsDraft) { state.tariffsDraft[el.dataset.tNum] = Number(el.value || 0); return; }
    if (el.dataset.tStr && state.tariffsDraft) { state.tariffsDraft[el.dataset.tStr] = el.value; return; }
    if (el.dataset.cIdx !== undefined && state.tariffsDraft) { const idx = Number(el.dataset.cIdx), key = el.dataset.cKey; if (state.tariffsDraft.clases[idx]) state.tariffsDraft.clases[idx][key] = Number(el.value || 0); }
  });

  root.addEventListener("change", (ev) => {
    const el = ev.target;
    if (el.dataset.reassignSelect && state.modal) state.modal.selectedId = Number(el.value || 0);
    if (el.dataset.smsPick) { state.smsPick[el.dataset.smsPick] = Number(el.value || 0); }
  });

  loadOverview(false);
})();
