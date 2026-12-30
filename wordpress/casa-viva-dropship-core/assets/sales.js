(function () {
  "use strict";
  if (!window.cvdSales) return;
  var list = document.getElementById("cvd-sales-list");
  var summary = document.getElementById("cvd-sales-summary");
  var filter = document.getElementById("cvd-sales-filter");
  var search = document.getElementById("cvd-sales-search");
  var message = document.getElementById("cvd-sales-message");
  // Pendientes / Cerrados (Nana, 12-oct): lo ya cerrado por caja va en su propia pestaña.
  // «Cerrado» = estado final de CVD_Sales::operation_status, sin más pasos posibles:
  // delivered (dinero recibido y completado, o recogido y pagado) y cancelled (cancelado, reembolsado o fallido).
  var views = document.getElementById("cvd-sales-views");
  var closedStatuses = ["delivered", "cancelled"];
  var view = "open"; // pestaña elegida; «Actualizar» y el refresco automático la respetan
  var lastData = null;
  var loadSeq = 0;
  function isClosed(status) { return closedStatuses.indexOf(status) !== -1; }
  function setView(next) {
    view = next === "closed" ? "closed" : "open";
    if (views) views.querySelectorAll("[data-sales-view]").forEach(function (tab) { tab.setAttribute("aria-pressed", tab.dataset.salesView === view ? "true" : "false"); });
  }
  var labels ={ new: "Nuevo", confirmed: "Confirmar", preparing: "Preparar", ready: "Listo para salir", picked_up: "Entregado al mensajero", delivered: "Registrar dinero recibido", incident: "Incidencia", cancelled: "Cancelar" };
  var moneyDialog = document.getElementById("cvd-money-dialog");
  // Tarjetas de la tienda (3.13.50): en transferencia o mixto se pregunta a qué tarjeta entró y el número
  // de la transferencia, para cuadrar luego con cada banco. Zelle y USDT ya dicen la cuenta: solo piden el número.
  var moneyMethod = document.getElementById("cvd-money-method");
  var moneyAccount = document.getElementById("cvd-money-account");
  var moneyReference = document.getElementById("cvd-money-reference");
  if (moneyAccount) moneyAccount.innerHTML = '<option value="">Elige la tarjeta</option>' + (cvdSales.accounts || []).map(function (a) { return '<option value="' + escapeText(a.id) + '">' + escapeText(a.name) + "</option>"; }).join("");
  function syncMoneyAccount() {
    if (!moneyAccount) return;
    var m = moneyMethod.value, card = m === "transfer" || m === "mixed", ref = card || m === "zelle" || m === "usdt" || m === "other";
    document.getElementById("cvd-money-account-row").hidden = !card;
    moneyAccount.required = m === "transfer"; // en mixto puede que no hubo transferencia
    document.getElementById("cvd-money-reference-row").hidden = !ref;
    if (!card) moneyAccount.value = "";
    if (!ref) moneyReference.value = "";
    // «Otra tarjeta…»: se escribe ahí mismo (nombre + últimos 4); solo administración puede guardarla en la lista.
    var typed = card && moneyAccount.value === "typed";
    document.getElementById("cvd-money-typed").hidden = !typed;
    document.getElementById("cvd-money-card-label").required = typed;
    document.getElementById("cvd-money-card-last4").required = typed;
    document.getElementById("cvd-money-save-row").hidden = !cvdSales.isAdmin;
    if (!typed) { document.getElementById("cvd-money-card-label").value = ""; document.getElementById("cvd-money-card-last4").value = ""; document.getElementById("cvd-money-save-card").checked = false; }
  }
  if (moneyMethod) moneyMethod.addEventListener("change", syncMoneyAccount);
  if (moneyAccount) moneyAccount.addEventListener("change", syncMoneyAccount);
  var scanner = document.getElementById("cvd-order-scanner");
  var stream = null;
  if(cvdSales.notificationsUrl)fetch(cvdSales.notificationsUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':cvdSales.nonce},body:JSON.stringify({id:0})}).catch(function(){});

  function escapeText(value) { var n = document.createElement("span"); n.textContent = String(value == null ? "" : value); return n.innerHTML; }
  async function api(url, options) {
    var response = await fetch(url, Object.assign({ credentials: "same-origin", headers: { "X-WP-Nonce": cvdSales.nonce, "Content-Type": "application/json" } }, options || {}));
    var data = await response.json();
    if (!response.ok) { var failure = new Error(data.message || "No se pudo completar la operación."); failure.code = data.code; failure.data = data; throw failure; }
    return data;
  }
  // 3.14.7 (Nana): cada producto con su precio, uno por renglón («2× Toalla — 15 USD c/u = 30 USD»).
  // 3.14.37 (Lennys 16 y 17-oct: «un cortinero que no era»): la foto de cada producto con su nombre y su color al lado,
  // para preparar sin confundir productos parecidos. Tocar la foto la abre grande. Sin foto, el renglón de siempre.
  function productLinks(products) {
    return '<span class="cvd-sale-products">' + products.map(function (p) {
      var text = escapeText(p.text || (p.quantity + " × " + p.name));
      var name = p.url ? '<a target="_blank" rel="noopener" href="' + escapeText(p.url) + '">' + text + "</a>" : text;
      var photo = p.image ? '<a class="cvd-sale-photo" target="_blank" rel="noopener" href="' + escapeText(p.imageLarge || p.image) + '"><img src="' + escapeText(p.image) + '" alt="' + escapeText("Foto: " + p.name) + '" loading="lazy" decoding="async" width="120" height="120"></a>' : "";
      return '<span class="cvd-sale-product' + (photo ? " has-photo" : "") + '">' + photo + '<span class="cvd-sale-product-text">' + name + (p.variation ? "<small>" + escapeText(p.variation) + "</small>" : "") + (!p.image ? "<small>⚠ Fotografía no verificada. Confirme producto y variación antes de preparar.</small>" : "") + "</span></span>";
    }).join("") + "</span>";
  }
  function actionLabel(order, status) {
    if (status === "ready" && order.fulfillment === "Recogida en tienda") return "Listo para recoger";
    if (status === "delivered" && order.fulfillment === "Recogida en tienda") return "Entregar al cliente";
    return labels[status] || status;
  }
  function actionButtons(order) {
    // 3.13.97: «Cancelar» va aparte (con motivo), ver extraButtons.
    return order.actions.filter(function (status) { return status !== "cancelled"; }).map(function (status) {
      var danger = status === "cancelled" || status === "incident" ? " is-warning" : status === "delivered" ? " is-success" : "";
      return '<button class="cvd-sale-action' + danger + '" data-order="' + order.id + '" data-status="' + status + '" data-pickup="' + (order.fulfillment === "Recogida en tienda" ? "1" : "0") + '" data-declared-usd="' + escapeText(order.declaredUsd || "") + '" data-declared-cup="' + escapeText(order.declaredCup || "") + '">' + escapeText(actionLabel(order, status)) + "</button>";
    }).join("");
  }
  // 3.13.97 (Ernesto, 14-oct): «Cambiar pedido» (antes de que el mensajero lo recoja) y «Cancelar pedido» (con motivo).
  // Core decide quién y cuándo (canEdit / canCancel); aquí solo se pintan.
  // 3.14.42 (Lennys 20-oct): poner o cambiar el vuelto que lleva el mensajero, aunque el pedido ya esté en la calle.
  function changeButton(order) {
    if (order.isPickup || order.status === "delivered" || order.status === "cancelled") return "";
    return '<button type="button" class="cvd-sale-extra" data-change-order="' + order.id + '" data-number="' + escapeText(order.number) + '" data-current="' + escapeText(order.change || "") + '">Vuelto</button>';
  }
  // Texto «5 USD + 500 CUP» → [{amount, currency}]; vacío o «0» = sin vuelto. null si no se entiende.
  function parseChange(text) {
    var t = String(text || "").trim();
    if (!t || t === "0" || /^sin/i.test(t)) return [];
    var out = [];
    var ok = t.split("+").every(function (part) {
      var m = part.trim().replace(",", ".").match(/^(\d+(?:\.\d+)?)\s*(usd|cup|mn|eur)?$/i);
      if (!m) return false;
      var cur = (m[2] || "USD").toUpperCase();
      out.push({ amount: Number(m[1]), currency: cur === "MN" ? "CUP" : cur });
      return true;
    });
    return ok ? out : null;
  }
  function changeText(list) { return (list || []).map(function (c) { return c.amount + " " + c.currency; }).join(" + "); }
  // 3.14.72: «Reservar» / «Quitar reserva» en las recogidas abiertas (la dependienta apunta lo que prometió la gestora o el cliente).
  function reservaButton(order) {
    if (!order.isPickup || order.status === "delivered" || order.status === "cancelled") return "";
    var has = order.reserva && order.reserva.active;
    return '<button type="button" class="cvd-sale-extra" data-reserva-order="' + order.id + '" data-number="' + escapeText(order.number) + '" data-gestora="' + escapeText((order.people && order.people.gestora && order.people.gestora.name) || "") + '"' + (has ? ' data-clear="1"' : '') + '>' + (has ? 'Quitar reserva' : 'Reservar') + '</button>';
  }
  // 3.14.195 (Ernesto 11-dic): solicitudes de cambio de productos de una gestora (el mensajero ya tiene el paquete): se aprueban o se rechazan aquí.
  function solicitudBlock(order) {
    return (order.solicitudes || []).map(function (r) {
      return '<div class="cvd-edit-warn" style="margin:.4em 0"><b>🟡 Solicitud de cambio' + (r.by ? " de " + escapeText(r.by) : "") + ':</b> ' + escapeText(r.summary)
        + '<div style="display:flex;gap:.5em;margin-top:.4em"><button type="button" class="cvd-sale-extra" data-solicitud="aprobar" data-order="' + order.id + '" data-req="' + escapeText(r.id) + '">Aprobar y aplicar</button>'
        + '<button type="button" class="cvd-sale-extra is-warning" data-solicitud="rechazar" data-order="' + order.id + '" data-req="' + escapeText(r.id) + '">Rechazar</button></div></div>';
    }).join("");
  }
  function extraButtons(order) {
    return solicitudBlock(order) + reservaButton(order) + changeButton(order) + (order.canEdit ? '<button type="button" class="cvd-sale-extra" data-edit-order="' + order.id + '">Cambiar pedido</button>' : "")
      // 3.14.116 (Ernesto 3-nov): pasar productos a un pedido nuevo para otro cliente (mismo vendedor, mismo total).
      + (order.canEdit && order.canSplit !== false ? '<button type="button" class="cvd-sale-extra" data-split-order="' + order.id + '">Dividir pedido</button>' : "")
      + (order.canCancel ? '<button type="button" class="cvd-sale-extra is-warning" data-cancel-order="' + order.id + '" data-number="' + escapeText(order.number) + '"' + (order.cancelNeedsReturn ? ' data-needs-return="1"' : "") + '>Cancelar pedido</button>' : "")
      // 3.14.104 (Ernesto 1-nov): un pedido cancelado por error (hasta 7 días) se puede reactivar.
      + (order.canReactivate ? '<button type="button" class="cvd-sale-extra" data-reactivate-order="' + order.id + '" data-number="' + escapeText(order.number) + '">Reactivar pedido</button>' : "");
  }
  // Mensajería: en qué punto va la entrega. Quién lo lleva sale arriba, en «Mensajero» (peopleRows).
  function messengerRow(order) {
    if (order.isPickup) return "";
    return '<p><b>Mensajería</b><span>' + escapeText(order.deliveryStatus || "No aplica") + '</span></p>';
  }
  // Gestora y mensajero de cada pedido, con su WhatsApp (3.13.78, Nana 12–13 oct: «en tienda debemos hacer esas anotaciones»).
  function waLink(phone) {
    var d = String(phone || "").replace(/\D/g, "");
    if (!d) return "";
    if (d.length === 8) d = "53" + d;
    var label = d.length === 10 && d.indexOf("53") === 0 ? "+53 " + d.slice(2, 6) + " " + d.slice(6) : "+" + d;
    return ' · <a target="_blank" rel="noopener" href="https://wa.me/' + d + '">' + escapeText(label) + "</a>";
  }
  function peopleRows(order) {
    var people = order.people || {}, g = people.gestora, m = people.messenger, messenger;
    var gestora = g ? escapeText(g.name) + waLink(g.phone) : "Venta directa (sin gestor/a)";
    if (people.pickup) messenger = "Recogida en tienda";
    else if (m && m.state === "assigned") messenger = escapeText(m.name) + waLink(m.phone) + (m.byGestora ? " (lo eligió quien vendió)" : "");
    else if (m) messenger = "Sin mensajero todavía · quien vendió pidió a " + escapeText(m.name) + waLink(m.phone);
    else messenger = "Sin mensajero todavía";
    return '<p class="cvd-sale-people"><b>Gestor/a</b><span><strong>' + gestora + '</strong></span></p><p class="cvd-sale-people"><b>Mensajero</b><span><strong>' + messenger + "</strong></span></p>";
  }
  // Cómo paga el cliente (3.13.67, Lennys): la misma cifra que lee el mensajero en su vale.
  // Zelle/PayPal: el cliente paga todo antes; la tienda verifica la captura antes de coordinar la entrega.
  function paymentRow(order) {
    var p = order.payment;
    if (!p || !p.text) return "";
    // 3.13.74: en la recogida en tienda, lo que se cobra al entregarlo en la tienda.
    var extra = order.isPickup
      ? (p.prepaid ? " · verifica la captura antes de entregarlo (sin devolución)" : " · se cobra en la tienda al recogerlo")
      : (p.prepaid ? " · verifica la captura antes de coordinar la entrega (sin devolución); el mensajero solo cobra su mensajería" : (p.kind === "transfer_cup" ? " · a la tarjeta de Casa Viva (no a la del mensajero): comprueba que llegó" : ""));
    return '<p><b>Pago</b><span' + (p.prepaid ? ' style="color:#a8641c;font-weight:700"' : "") + ">💳 " + escapeText(p.text + extra) + "</span></p>";
  }
  // Vuelto (3.14.18, Zaymi): con cuánto paga el cliente y cuánto hay que devolverle; en la recogida y en el domicilio.
  function changeRow(order) {
    if (!order.change) return "";
    return '<p><b>Vuelto</b><span style="color:#a8641c;font-weight:700">💵 ' + escapeText(order.change) + "</span></p>";
  }
  // Armado por el mensajero (3.13.70, Ernesto): se cobra aparte, como la mensajería; no está en el total.
  function assemblyRow(order) {
    var a = order.assembly;
    if (!a || !a.text) return "";
    return '<p><b>Armado</b><span style="color:#a35a1f;font-weight:700">🔧 ' + escapeText(a.text) + "</span></p>";
  }
  function commercialData(order) {
    var rows = []; // la gestora ya sale arriba (peopleRows); aquí solo la comisión, que solo ve administración
    if (Object.prototype.hasOwnProperty.call(order, "commission") && Object.prototype.hasOwnProperty.call(order, "commissionStatus")) {
      rows.push('<p><b>Comisión</b><span>' + escapeText(Number(order.commission || 0).toFixed(2) + " · " + order.commissionStatus) + '</span></p>');
    }
    return rows.join("");
  }
  // 3.14.72 (Pilar 3, caso #5551): la reserva de una recogida («Kay pidió guardarlo hasta mañana») en rojo, arriba de la tarjeta.
  function reservaBanner(order) {
    var r = order.reserva;
    if (!r || order.status === "delivered" || order.status === "cancelled") return "";
    if (r.active) return '<p class="cvd-sale-reserva is-active" role="alert">⛔ ' + escapeText(r.text) + (r.note ? '<small>' + escapeText(r.note) + '</small>' : '') + '<small>No lo canceles ni lo des a otra persona' + (cvdSales.isAdmin ? '' : '. Si hace falta, habla con Lennys') + '.</small></p>';
    return '<p class="cvd-sale-reserva is-expired" role="note">⏰ ' + escapeText(r.text) + '<small>Pregunta si el cliente viene.</small></p>';
  }
  function paint(data) {
    var cards = [["new", "Nuevos"], ["preparing", "Preparando"], ["ready", "Listos"], ["with_courier", "En camino"]];
    summary.innerHTML = cards.map(function (x) { return '<button type="button" data-summary-status="' + x[0] + '"><span>' + x[1] + '</span><strong>' + (data.summary[x[0]] || 0) + "</strong></button>"; }).join("");
    // Cuántos hay en cada pestaña (con la búsqueda aplicada) y solo las tarjetas de la pestaña elegida.
    var counts = { open: 0, closed: 0 };
    Object.keys(data.summary || {}).forEach(function (status) { counts[isClosed(status) ? "closed" : "open"] += Number(data.summary[status]) || 0; });
    if (views) views.querySelectorAll("[data-sales-view]").forEach(function (tab) { var n = tab.querySelector("b"); if (n) n.textContent = counts[tab.dataset.salesView] || 0; });
    var orders = data.orders.filter(function (order) { return isClosed(order.status) === (view === "closed"); });
    if (!orders.length) {
      var empty = filter.value || search.value.trim() ? "No hay pedidos con este filtro." : (view === "closed" ? "Todavía no hay pedidos cerrados." : "No hay pedidos pendientes.");
      var other = view === "closed" ? counts.open : counts.closed;
      if (search.value.trim() && other) empty += " Hay " + other + " en «" + (view === "closed" ? "Pendientes" : "Cerrados") + "».";
      list.innerHTML = "<p>" + escapeText(empty) + "</p>"; return;
    }
    list.innerHTML = orders.map(function (order) {
      var phone = order.phone ? '<a href="tel:' + escapeText(order.phone) + '">' + escapeText(order.phone) + "</a>" : "";
      var wa = order.phone ? '<a class="cvd-sale-wa" target="_blank" rel="noopener" href="https://wa.me/' + escapeText(order.phone.replace(/\D/g, "")) + '">WhatsApp</a>' : "";
      // Pedido de prueba (3.13.54): cartel grande arriba; el servidor no lo deja salir al reparto.
      var test = order.testOrder ? '<p class="cvd-sale-test" role="note" style="margin:0 0 10px;padding:10px 12px;border-radius:12px;background:#b3261e;color:#fff;font-weight:800;font-size:1.15em;letter-spacing:.02em;text-align:center">PRUEBA — no preparar<br><small style="font-weight:600;font-size:.75em">No sale al reparto ni a ningún mensajero</small></p>' : '';
      return '<article class="cvd-sale-card' + (order.testOrder ? ' is-test' : '') + '">' + test + reservaBanner(order) + '<div class="cvd-sale-top"><div><span class="cvd-sale-status is-' + order.status + '">' + escapeText(order.statusLabel) + '</span><h2>Pedido #' + escapeText(order.number) + '</h2><small>' + escapeText(order.date) + '</small></div><div class="cvd-sale-code"><canvas data-order-code="' + escapeText(order.orderCode) + '"></canvas><small>' + escapeText(order.orderCode) + '</small></div><strong>' + escapeText(order.total) + (order.shippingCup && !/CUP/i.test(order.total) ? ' + ' + escapeText(order.shippingCup) + ' CUP' : '') + '</strong></div><div class="cvd-sale-data"><p><b>Cliente</b><span>' + escapeText(order.customer) + " · " + phone + '</span></p>' + peopleRows(order) + '<p><b>Entrega</b><span>' + escapeText(order.fulfillment + " · " + order.address) + '</span></p>' + paymentRow(order) + changeRow(order) + assemblyRow(order) + (order.deliveryWhen ? '<p><b>Día</b><span' + (order.deliveryFuture ? ' style="color:#a8641c;font-weight:700"' : '') + '>📅 ' + escapeText(order.deliveryWhen) + '</span></p>' : '') + '<p><b>Productos</b><span>' + productLinks(order.products) + '</span></p>' + messengerRow(order) + commercialData(order) + (order.cancelReason && order.status === "cancelled" ? '<p><b>Motivo</b><span>' + escapeText(order.cancelReason) + '</span></p>' : '') + '</div><div class="cvd-sale-actions">' + actionButtons(order) + extraButtons(order) + (order.canReturn ? '<button type="button" class="cvd-sale-return is-warning" data-return-order="' + order.id + '">Devolución</button>' : '') + (order.trackingUrl ? '<button type="button" data-copy-tracking="' + escapeText(order.trackingUrl) + '">Copiar seguimiento</button>' : '') + wa + (cvdSales.isAdmin && order.adminUrl ? '<a href="' + escapeText(order.adminUrl) + '" target="_blank" rel="noopener">Ver pedido</a>' : '') + '</div></article>';
    }).join("");
    if (window.CVQRCode) document.querySelectorAll("[data-order-code]").forEach(function (canvas) { window.CVQRCode.toCanvas(canvas, canvas.dataset.orderCode, { width: 84, margin: 1 }); });
  }
  // 3.14.18 (33/33/33): lo que lleva cada dependienta por extras en tienda (últimos 35 días). Administración ve a todas.
  async function loadExtras() {
    var box = document.getElementById("cvd-sales-extras");
    if (!box) { box = document.createElement("div"); box.id = "cvd-sales-extras"; box.style.cssText = "margin:.5em 0 1em;padding:.75em 1em;border-radius:12px;background:#fbf3e6;border:1px solid #ecd9b8;font-size:.95em"; if (list && list.parentNode) list.parentNode.insertBefore(box, list); }
    var r;
    try { r = await api(cvdSales.url + "/extras", { method: "GET" }); } catch (e) { box.hidden = true; return; }
    var rows = r.rows || [];
    if (!rows.length) { box.hidden = true; return; }
    var usd = function (v) { return v === null || v === undefined ? "—" : Number(v).toFixed(2).replace(".", ","); };
    var head = r.admin ? "<b>Extras en tienda</b> · últimos 35 días" : "<b>Tus extras en tienda</b> · llevas <b>" + usd(r.staffTotal) + " USD</b> de premio · se pagan un día fijo a la semana";
    box.hidden = false;
    box.innerHTML = '<details><summary>' + head + "</summary>" + rows.map(function (x) { return '<p style="margin:.4em 0">#' + escapeText(x.number) + " · " + escapeText(x.date) + " · " + escapeText(x.qty + "× " + x.name) + " · gestora " + escapeText(x.gestoraName || "—") + (x.profit === null ? ' · <b style="color:#a35a1f">sin costo apuntado: avisa a Lennys</b>' : (r.admin ? " · ganancia " + usd(x.profit) + " → gestora " + usd(x.gestora) + " · " + escapeText(x.staffName || "sin dependienta") + " " + usd(x.staff) + " · tienda " + usd(x.store) : " · tu parte <b>" + usd(x.staff) + " USD</b>")) + (x.closed ? "" : " · <i>pedido aún abierto</i>") + "</p>"; }).join("") + "</details>";
  }
  async function load() {
    loadExtras();
    var mine = ++loadSeq; // si llegan dos respuestas, solo pinta la última pedida (no vuelve un filtro viejo)
    message.textContent = "Actualizando…";
    var params = new URLSearchParams();
    if (filter.value) params.set("status", filter.value);
    if (search.value.trim()) params.set("search", search.value.trim());
    try { var data = await api(cvdSales.url + (params.toString() ? "?" + params : ""), { method: "GET" }); if (mine !== loadSeq) return; lastData = data; paint(data); message.textContent = ""; }
    catch (error) { if (mine !== loadSeq) return; message.textContent = error.message; message.className = "is-error"; }
  }
  list.addEventListener("click", async function (event) {
    var copy = event.target.closest('[data-copy-tracking]');
    if (copy) { try { await navigator.clipboard.writeText(copy.dataset.copyTracking); copy.textContent = 'Copiado'; } catch (error) { message.textContent = 'No se pudo copiar el enlace.'; } return; }
    // Devolución de un pedido cerrado (D30): vuelve el stock, se anula la comisión de la gestora y,
    // si se indica, la ganancia del mensajero. Queda escrito el dinero devuelto al cliente.
    var ret = event.target.closest("[data-return-order]");
    if (ret) {
      var reason = window.prompt("Devolución del pedido #" + ret.dataset.returnOrder + "\n\n¿Por qué se devuelve? (obligatorio)");
      if (!reason || !reason.trim()) return;
      var refundUsd = window.prompt("¿Cuántos USD se le devuelven al cliente? (0 si ninguno)", "0"); if (refundUsd === null) return;
      var refundCup = window.prompt("¿Cuántos CUP se le devuelven al cliente? (0 si ninguno)", "0"); if (refundCup === null) return;
      var voidMessenger = window.confirm("¿Anular también la ganancia del mensajero?\n\nAceptar = sí, se anula (por ejemplo, entrega mal hecha)\nCancelar = no, se le paga (hizo su trabajo)");
      if (!window.confirm("Confirmar devolución del #" + ret.dataset.returnOrder + ":\n• Se devuelve " + refundUsd + " USD + " + refundCup + " CUP\n• El producto vuelve al stock\n• Se anula la comisión de quien vendió\n• Ganancia del mensajero: " + (voidMessenger ? "ANULADA" : "se mantiene"))) return;
      ret.disabled = true; message.textContent = "Registrando devolución…";
      try { await api(cvdSales.url + "/" + ret.dataset.returnOrder + "/return", { method: "POST", body: JSON.stringify({ reason: reason, refundUsd: refundUsd, refundCup: refundCup, voidMessenger: voidMessenger }) }); message.textContent = "Devolución registrada."; await load(); }
      catch (error) { message.textContent = error.message; message.className = "is-error"; ret.disabled = false; }
      return;
    }
    var reservaBtn = event.target.closest("[data-reserva-order]");
    if (reservaBtn) {
      var rUrl = cvdSales.url + "/" + reservaBtn.dataset.reservaOrder + "/reserva", rBody;
      if (reservaBtn.dataset.clear) {
        if (!window.confirm("¿Quitar la reserva del pedido #" + reservaBtn.dataset.number + "?\n\nDespués se podrá cancelar si el cliente no pasa.")) return;
        rBody = { clear: true };
      } else {
        var rUntil = window.prompt("Pedido #" + reservaBtn.dataset.number + "\n\n¿Hasta qué día se guarda? (mañana, viernes o 29/10)", "mañana"); if (!rUntil || !rUntil.trim()) return;
        var rBy = window.prompt("¿Quién pidió guardarlo?", reservaBtn.dataset.gestora || ""); if (rBy === null) return;
        var rNote = window.prompt("Nota para la tienda (opcional)", "");
        rBody = { until: rUntil.trim(), by: (rBy || "").trim(), note: (rNote || "").trim() };
      }
      reservaBtn.disabled = true; message.className = ""; message.textContent = "Guardando…";
      try { var rDone = await api(rUrl, { method: "POST", body: JSON.stringify(rBody) }); await load(); message.textContent = rDone.message || "Listo."; }
      catch (error) { message.textContent = error.message; message.className = "is-error"; reservaBtn.disabled = false; }
      return;
    }
    var cancelBtn = event.target.closest("[data-cancel-order]");
    if (cancelBtn) {
      var why = window.prompt("Cancelar el pedido #" + cancelBtn.dataset.number + "\n\n¿Por qué se cancela? (obligatorio, una frase corta)");
      if (why === null) return;
      if (why.trim().length < 3) { message.className = "is-error"; message.textContent = "Para cancelar hay que escribir el motivo."; return; }
      // 3.14.104: el mensajero tenía el paquete; solo se cancela si ya lo devolvió a la tienda.
      var returned = cancelBtn.dataset.needsReturn === "1";
      if (returned && !window.confirm("El mensajero tenía el paquete del pedido #" + cancelBtn.dataset.number + ".\n\n¿Ya lo devolvió y está aquí en la tienda?\n\nAceptar = sí, está en la tienda\nCancelar = todavía no")) return;
      if (!window.confirm("¿Seguro que cancelas el pedido #" + cancelBtn.dataset.number + "?\n\n• Las existencias vuelven a la tienda\n• La comisión de quien vendió queda anulada\n• No se puede deshacer\n\nMotivo: " + why.trim())) return;
      cancelBtn.disabled = true; message.className = ""; message.textContent = "Cancelando…";
      try {
        var cancelUrl = cvdSales.url + "/" + cancelBtn.dataset.cancelOrder + "/cancel";
        var done;
        try { done = await api(cancelUrl, { method: "POST", body: JSON.stringify({ reason: why.trim(), returnedToStore: returned }) }); }
        catch (first) {
          // 3.14.72: con reserva vigente, administración confirma una segunda vez (la dependienta ni llega aquí: no ve el botón).
          var info = first.data && first.data.data;
          if (!(info && info.needsConfirm) || !window.confirm("⛔ " + first.message + "\n\nAceptar = cancelar igual\nCancelar = dejarlo como está")) throw first;
          done = await api(cancelUrl, { method: "POST", body: JSON.stringify({ reason: why.trim(), confirmReserva: true, returnedToStore: returned }) });
        }
        await load(); message.className = done.messenger ? "is-error" : ""; message.textContent = done.message || "Pedido cancelado.";
      }
      catch (error) { message.textContent = error.message; message.className = "is-error"; cancelBtn.disabled = false; }
      return;
    }
    var reactivateBtn = event.target.closest("[data-reactivate-order]");
    if (reactivateBtn) {
      var whyBack = window.prompt("Reactivar el pedido #" + reactivateBtn.dataset.number + "\n\n¿Por qué se reactiva? (obligatorio, una frase corta)");
      if (whyBack === null) return;
      if (whyBack.trim().length < 3) { message.className = "is-error"; message.textContent = "Para reactivar hay que escribir el motivo."; return; }
      if (!window.confirm("¿Reactivas el pedido #" + reactivateBtn.dataset.number + "?\n\n• Vuelve a «En espera»\n• Las existencias se descuentan otra vez\n• La comisión de quien vendió vuelve a pendiente\n\nMotivo: " + whyBack.trim())) return;
      reactivateBtn.disabled = true; message.className = ""; message.textContent = "Reactivando…";
      try {
        var back = await api(cvdSales.url + "/" + reactivateBtn.dataset.reactivateOrder + "/reactivate", { method: "POST", body: JSON.stringify({ reason: whyBack.trim() }) });
        await load(); message.className = ""; message.textContent = back.message || "Pedido reactivado.";
      }
      catch (error) { message.textContent = error.message; message.className = "is-error"; reactivateBtn.disabled = false; }
      return;
    }
    var changeBtn = event.target.closest("[data-change-order]");
    if (changeBtn) {
      var answer = window.prompt("Vuelto del pedido #" + changeBtn.dataset.number + "\n\nAhora: " + (changeBtn.dataset.current || "sin vuelto") + "\n\n¿Cuánto vuelto lleva el mensajero? Ej.: 5 USD · 500 CUP · 5 USD + 500 CUP\n(vacío o 0 = sin vuelto)", "");
      if (answer === null) return;
      var list = parseChange(answer);
      if (!list) { message.className = "is-error"; message.textContent = "No entendí el vuelto. Escribe por ejemplo: 5 USD o 500 CUP."; return; }
      changeBtn.disabled = true; message.className = ""; message.textContent = "Guardando el vuelto…";
      try { var ch = await api(cvdSales.url + "/" + changeBtn.dataset.changeOrder + "/change", { method: "POST", body: JSON.stringify({ changeRequired: list }) }); await load(); message.textContent = ch.message || "Vuelto guardado."; }
      catch (error) { message.textContent = error.message; message.className = "is-error"; changeBtn.disabled = false; }
      return;
    }
    var solBtn = event.target.closest("[data-solicitud]");
    if (solBtn) {
      var decision = solBtn.dataset.solicitud, note = "";
      if (decision === "rechazar") { note = window.prompt("¿Por qué se rechaza? (la gestora lo verá)", "") || ""; if (note === "") return; }
      else if (!window.confirm("Se aplican los cambios al pedido (existencias y total se recalculan) y se avisa al mensajero. ¿Aprobar?")) return;
      solBtn.disabled = true; message.className = ""; message.textContent = "Guardando…";
      try { var sr = await api(cvdSales.url + "/" + solBtn.dataset.order + "/solicitud", { method: "POST", body: JSON.stringify({ request: solBtn.dataset.req, decision: decision, note: note }) }); await load(); message.textContent = sr.message || "Hecho."; }
      catch (error) { message.textContent = error.message; message.className = "is-error"; solBtn.disabled = false; }
      return;
    }
    var editBtn = event.target.closest("[data-edit-order]");
    if (editBtn) { openEdit(editBtn.dataset.editOrder); return; }
    var splitBtn = event.target.closest("[data-split-order]");
    if (splitBtn) { openSplit(splitBtn.dataset.splitOrder); return; }
    var button = event.target.closest(".cvd-sale-action"); if (!button) return;
    var status = button.dataset.status;
    if (status === "delivered") {
      var pickup = button.dataset.pickup === "1";
      document.getElementById("cvd-money-order").value = button.dataset.order;
      document.getElementById("cvd-money-pickup").value = pickup ? "1" : "0";
      document.getElementById("cvd-money-title").textContent = pickup ? "Confirmar recogida y cobro" : "Dinero recibido";
      var handover = document.getElementById("cvd-handover-confirmed");
      handover.closest("label").hidden = !pickup;
      handover.required = pickup;
      handover.checked = false;
      var card = button.closest(".cvd-sale-card");
      document.getElementById("cvd-money-usd").value = ((card && card.querySelector(".cvd-sale-top>strong").textContent.match(/[\d.,]+/)) || [""])[0].replace(",", ".");
      // Lo que el mensajero declaró por WhatsApp: se propone tal cual; si la tienda cuenta otra cosa, Core lo anota.
      var declaredUsd = button.dataset.declaredUsd, declaredCup = button.dataset.declaredCup;
      // 3.13.67: la forma de pago del pedido (Efectivo CUP, Zelle…) y su cifra; los euros van a la observación.
      var sale = lastData && (lastData.orders || []).filter(function (o) { return String(o.id) === String(button.dataset.order); })[0];
      var pay = sale && sale.payment, declaredEur = sale ? Number(sale.declaredEur || 0) : 0, moneyNote = document.getElementById("cvd-money-note");
      if (/^Cobrado en euros:/.test(moneyNote.value)) moneyNote.value = ""; // lo puso otro pedido
      if (pay && pay.amount && !(Number(declaredUsd) > 0 || Number(declaredCup) > 0)) {
        document.getElementById("cvd-money-usd").value = pay.currency === "USD" ? pay.amount : "0";
        document.getElementById("cvd-money-cup").value = pay.currency === "CUP" ? pay.amount : "0";
        document.getElementById("cvd-money-method").value = { cash_usd: "cash_usd", cash_cup: "cash_cup", transfer_cup: "cash_cup", clasica: "transfer", zelle: "zelle" }[pay.kind] || "other";
        if (pay.currency === "EUR") moneyNote.value = "Cobrado en euros: " + (declaredEur || pay.amount) + " EUR";
        declaredUsd = ""; declaredCup = "";
      }
      if (declaredUsd || declaredCup) {
        document.getElementById("cvd-money-usd").value = declaredUsd || "0";
        document.getElementById("cvd-money-cup").value = declaredCup || "0";
        document.getElementById("cvd-money-method").value = Number(declaredUsd) > 0 && Number(declaredCup) > 0 ? "mixed" : (Number(declaredUsd) > 0 ? "cash_usd" : "cash_cup");
        document.getElementById("cvd-money-title").textContent = "Dinero recibido · el mensajero declaró " + (declaredUsd || 0) + " USD + " + (declaredCup || 0) + " CUP";
        if (pay) document.getElementById("cvd-money-method").value = { cash_usd: "cash_usd", cash_cup: "cash_cup", transfer_cup: "cash_cup", clasica: "transfer", zelle: "zelle" }[pay.kind] || "other";
      }
      if (pay && pay.text) document.getElementById("cvd-money-title").textContent += " · Pago: " + pay.text;
      // 3.14.38 (Lennys 18-oct): el mensajero no marcó «entregado»; al registrar el dinero queda entregado y se avisa a la gestora.
      if (sale && sale.storeMarksDelivered) document.getElementById("cvd-money-title").textContent += " · El mensajero no marcó «entregado»: al guardar queda entregado y cerrado";
      syncMoneyAccount(); moneyDialog.showModal(); return;
    }
    if (status === "cancelled" && !window.confirm("¿Cancelar el pedido? Se repondrá el stock y se cancelará la comisión.")) return;
    button.disabled = true; message.textContent = "Guardando…";
    try { var saved = await api(cvdSales.url + "/" + button.dataset.order + "/status", { method: "POST", body: JSON.stringify({ status: status }) }); await load(); if (saved && saved.notice) { message.textContent = saved.notice; message.className = "is-error"; } }
    catch (error) { message.textContent = error.message; message.className = "is-error"; button.disabled = false; }
  });
  // ---------- Cambiar pedido (3.13.97) ----------
  // Nombre, teléfono, dirección, día y franja, nota y productos (cantidad, quitar, añadir). Core valida y deja nota.
  var editDialog = document.createElement("dialog");
  editDialog.id = "cvd-edit-dialog";
  list.parentNode.appendChild(editDialog);
  var editState = null;
  function editField(label, name, value, extra) { return '<label>' + escapeText(label) + '<input name="' + name + '" value="' + escapeText(value || "") + '"' + (extra || "") + "></label>"; }
  function paintAdded() {
    var box = editDialog.querySelector("[data-added]");
    box.innerHTML = editState.add.map(function (a, i) { return '<p class="cvd-edit-line"><span>+ ' + escapeText(a.name) + '</span><input type="number" min="1" max="999" inputmode="numeric" data-add-qty="' + i + '" value="' + a.qty + '" aria-label="Cantidad"><button type="button" data-add-rm="' + i + '" aria-label="Quitar">✕</button></p>'
      // 3.14.18 (33/33/33): en pedidos de gestora, marcar si la clienta lo eligió aquí en la tienda.
      + (editState.gestora ? '<label class="cvd-edit-extra" style="display:flex;gap:.5em;align-items:flex-start;margin:-.25em 0 .75em;font-size:.92em"><input type="checkbox" data-add-extra="' + i + '"' + (a.extra ? " checked" : "") + '><span><b>Extra en tienda</b> — la clienta lo eligió aquí. ' + escapeText(editState.gestoraName || "La gestora") + ' cobra su comisión normal también por esto. Va al precio de la tienda.</span></label>' : ""); }).join("");
  }
  async function openEdit(id) {
    message.className = ""; message.textContent = "Abriendo el pedido…";
    var d;
    try { d = await api(cvdSales.url + "/" + id + "/edit", { method: "GET" }); }
    catch (error) { message.className = "is-error"; message.textContent = error.message; return; }
    message.textContent = "";
    if (!d.editable) { message.className = "is-error"; message.textContent = d.why || "Este pedido ya no se puede cambiar."; return; }
    editState = { id: d.id, add: [], gestora: !!d.gestoraOrder, gestoraName: d.gestoraName || "", pickup: !!d.pickup };
    var windows = [["", "A cualquier hora"], ["morning", "Por la mañana"], ["afternoon", "Por la tarde"]];
    editDialog.innerHTML = '<form method="dialog" id="cvd-edit-form"><h2>Cambiar pedido #' + escapeText(d.number) + '</h2>'
      + (d.phase === "courier" ? '<p class="cvd-edit-warn">📦 El mensajero ya tiene el paquete' + (d.messenger ? ' (<b>' + escapeText(d.messenger.name) + '</b>)' : '') + '. Puedes cambiar lo que haga falta: al guardar se le avisa solo (Pa\'llá y WhatsApp) y queda anotado. Si quitas o bajas un producto, el mensajero tiene que devolverlo.</p>'
        : d.phase === "final" ? '<p class="cvd-edit-warn">Pedido ya entregado: solo administración corrige el contacto (nombre, teléfono, dirección y nota).</p>'
        : (d.messenger ? '<p class="cvd-edit-warn">Ya lo tiene asignado <b>' + escapeText(d.messenger.name) + '</b>. Al guardar se le avisa solo.</p>' : ''))
      + '<div class="cvd-edit-two">' + editField("Nombre", "firstName", d.firstName, (d.firstName ? ' required' : '') + ' maxlength="60"') + editField("Apellidos", "lastName", d.lastName, ' maxlength="60"') + '</div>'
      + editField("Teléfono", "phone", d.phone, ' inputmode="tel"' + (d.pickup ? '' : ' required') + ' maxlength="30"')
      + (d.pickup ? '<p class="cvd-edit-hint">Recogida en tienda.</p>'
        : editField("Dirección", "address", d.address, ' maxlength="200"') + (d.locality ? '<p class="cvd-edit-hint">Reparto: ' + escapeText(d.locality) + '. Si cambia de municipio o de reparto, cancélalo y que se haga de nuevo (cambia la mensajería).</p>' : '')
          + '<div class="cvd-edit-two"><label>Día de entrega<input type="date" name="deliveryDate" value="' + escapeText(d.date) + '" min="' + escapeText(d.minDate) + '" max="' + escapeText(d.maxDate) + '"></label><label>Franja<select name="deliveryWindow">' + windows.map(function (w) { return '<option value="' + w[0] + '"' + (w[0] === (d.window || "") ? " selected" : "") + ">" + w[1] + "</option>"; }).join("") + '</select></label></div><p class="cvd-edit-hint">Día vacío = lo antes posible. Ahora: ' + escapeText(d.whenLabel) + '</p>')
      + (d.contactOnly ? "" : '<label>Forma de pago<select name="paymentKind"><option value="">' + (d.paymentKind ? "Sin cambiar" : "Sin definir") + '</option>' + (d.paymentKinds || []).filter(function (k) { return k.kind !== d.paymentKind; }).map(function (k) { return '<option value="' + escapeText(k.kind) + '">' + escapeText(k.label) + '</option>'; }).join("") + '</select></label><p class="cvd-edit-hint">Cambia lo que cobra el mensajero; el importe se recalcula con la tasa de hoy.</p>')
      + (d.pickup || d.contactOnly ? "" : '<label>Vuelto que lleva el mensajero<input name="changeRequired" value="' + escapeText(changeText(d.change)) + '" placeholder="Ej.: 5 USD · 500 CUP (vacío = sin vuelto)" autocomplete="off"></label><p class="cvd-edit-hint">Sale del fondo de la caja y vuelve con el cobro: no es venta.</p>')
      + '<label>Nota del pedido<textarea name="note" rows="2" maxlength="500">' + escapeText(d.note) + '</textarea></label>'
      + '<h3>Productos</h3>' + d.lines.map(function (l) { return '<p class="cvd-edit-line"><span>' + escapeText(l.name) + (l.extra ? " · <small>extra en tienda</small>" : "") + '</span><input type="number" min="0" max="999" inputmode="numeric" data-line="' + l.itemId + '" value="' + l.qty + '" aria-label="Cantidad"></p>'; }).join("")
      + '<p class="cvd-edit-hint">Pon 0 para quitar un producto. Las existencias se ajustan solas.</p>'
      + '<label>Añadir otro producto<input type="search" data-product-q placeholder="Nombre o código" autocomplete="off"></label><div data-found></div><div data-added></div>'
      + '<p data-edit-msg role="status" class="is-error"></p>'
      + '<div class="cvd-edit-buttons"><button value="cancel" formnovalidate>Volver</button><button id="cvd-edit-submit" value="default">Guardar cambios</button></div></form>';
    editDialog.showModal();
  }
  var searchTimer = null;
  editDialog.addEventListener("input", function (event) {
    var q = event.target.closest("[data-product-q]");
    var addQty = event.target.closest("[data-add-qty]");
    if (addQty) { editState.add[Number(addQty.dataset.addQty)].qty = Math.max(1, parseInt(addQty.value, 10) || 1); return; }
    var addExtra = event.target.closest("[data-add-extra]");
    if (addExtra) { editState.add[Number(addExtra.dataset.addExtra)].extra = addExtra.checked; return; }
    if (!q) return;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(async function () {
      var box = editDialog.querySelector("[data-found]");
      if (q.value.trim().length < 2) { box.innerHTML = ""; return; }
      try {
        var r = await api(cvdSales.url + "/products?q=" + encodeURIComponent(q.value.trim()) + "&order=" + encodeURIComponent(editState.id), { method: "GET" });
        box.innerHTML = (r.products || []).length ? r.products.map(function (p) { return '<button type="button" class="cvd-edit-found" data-pick="' + p.wooId + '" data-name="' + escapeText(p.name) + '">' + escapeText(p.name) + " · " + escapeText(p.price) + " USD" + (p.gestoraPrice ? " (precio de la gestora)" : "") + (p.stock === null ? "" : " · quedan " + p.stock) + "</button>"; }).join("") : '<p class="cvd-edit-hint">No encontré ese producto.</p>';
      } catch (error) { box.innerHTML = '<p class="cvd-edit-hint">' + escapeText(error.message) + "</p>"; }
    }, 300);
  });
  editDialog.addEventListener("click", function (event) {
    var pick = event.target.closest("[data-pick]");
    if (pick) { editState.add.push({ wooId: Number(pick.dataset.pick), name: pick.dataset.name, qty: 1 }); editDialog.querySelector("[data-found]").innerHTML = ""; editDialog.querySelector("[data-product-q]").value = ""; paintAdded(); return; }
    var rm = event.target.closest("[data-add-rm]");
    if (rm) { editState.add.splice(Number(rm.dataset.addRm), 1); paintAdded(); }
  });
  editDialog.addEventListener("submit", async function (event) {
    if (event.submitter && event.submitter.value === "cancel") return;
    event.preventDefault();
    var f = event.target, msg = editDialog.querySelector("[data-edit-msg]"), submit = document.getElementById("cvd-edit-submit");
    var lines = Array.prototype.map.call(f.querySelectorAll("[data-line]"), function (i) { return { itemId: Number(i.dataset.line), qty: Math.max(0, parseInt(i.value, 10) || 0) }; });
    if (lines.every(function (l) { return l.qty === 0; }) && !editState.add.length) { msg.textContent = "El pedido no puede quedar sin productos. Si ya no lo quieren, cancélalo."; return; }
    var body = { lastName: f.elements.lastName.value, note: f.elements.note.value, lines: lines, add: editState.add.map(function (a) { return { wooId: a.wooId, qty: a.qty, extra: !!a.extra }; }) };
    // Los vales pueden no tener nombre; en recogida el teléfono también puede faltar.
    // Omitir estos campos vacíos conserva los datos existentes y la validación de Core.
    if (f.elements.firstName.value.trim()) body.firstName = f.elements.firstName.value;
    if (!editState.pickup || f.elements.phone.value.trim()) body.phone = f.elements.phone.value;
    if (f.elements.address) body.address = f.elements.address.value;
    if (f.elements.changeRequired) {
      var vuelto = parseChange(f.elements.changeRequired.value);
      if (!vuelto) { msg.textContent = "No entendí el vuelto. Escribe por ejemplo: 5 USD o 500 CUP (vacío = sin vuelto)."; return; }
      body.changeRequired = vuelto;
    }
    if (f.elements.paymentKind && f.elements.paymentKind.value) body.paymentKind = f.elements.paymentKind.value;
    if (f.elements.deliveryDate) { body.deliveryDate = f.elements.deliveryDate.value; body.deliveryWindow = f.elements.deliveryWindow.value; }
    submit.disabled = true; msg.textContent = "";
    try {
      var r = await api(cvdSales.url + "/" + editState.id + "/edit", { method: "POST", body: JSON.stringify(body) });
      editDialog.close(); await load();
      message.className = r.messenger ? "is-error" : ""; message.textContent = r.message || "Pedido cambiado.";
    } catch (error) { msg.textContent = error.message; }
    finally { submit.disabled = false; }
  });

  // ---------- Dividir pedido (3.14.116, Ernesto 3-nov; caso #6062 → #6102) ----------
  // Pasa productos elegidos a un pedido NUEVO con otro cliente y otra dirección. Mismo vendedor y mismos precios;
  // el total de los dos es el de antes; existencias y caja quedan igual; sin aviso al cliente. Core valida todo.
  var splitDialog = document.createElement("dialog");
  splitDialog.id = "cvd-split-dialog";
  list.parentNode.appendChild(splitDialog);
  var splitState = null;
  function splitRequestId() { try { if (window.crypto && crypto.randomUUID) return crypto.randomUUID(); } catch (ignore) {} return "s" + Date.now().toString(36) + Math.random().toString(36).slice(2, 10); }
  async function openSplit(id) {
    message.className = ""; message.textContent = "Abriendo el pedido…";
    var d;
    try { d = await api(cvdSales.url + "/" + id + "/edit", { method: "GET" }); }
    catch (error) { message.className = "is-error"; message.textContent = error.message; return; }
    message.textContent = "";
    if (!d.editable || d.canSplit === false) { message.className = "is-error"; message.textContent = d.why || "El mensajero ya recogió el paquete: ya no se divide. Si hace falta, habla con él y con Lennys."; return; }
    var units = d.lines.reduce(function (n, l) { return n + Number(l.qty || 0); }, 0);
    if (units < 2) { message.className = "is-error"; message.textContent = "Este pedido tiene un solo producto: no hay nada que dividir. Para otro cliente, usa «Cambiar pedido»."; return; }
    splitState = { id: d.id, number: d.number, currency: d.currency, total: d.total, lines: d.lines, request: splitRequestId() };
    var windows = [["", "A cualquier hora"], ["morning", "Por la mañana"], ["afternoon", "Por la tarde"]];
    splitDialog.innerHTML = '<form method="dialog" id="cvd-split-form"><h2>Dividir pedido #' + escapeText(d.number) + '</h2>'
      + '<p class="cvd-edit-hint">Elige qué pasa a un pedido NUEVO para otro cliente. Mismo vendedor y mismos precios; los dos juntos suman lo mismo que ahora. Las existencias y la caja no cambian. <b>Sin aviso al cliente.</b></p>'
      + (d.messenger ? '<p class="cvd-edit-warn">Este pedido ya lo tiene <b>' + escapeText(d.messenger.name) + '</b>. Avísale de lo que ya no lleva.</p>' : '')
      + '<h3>¿Qué pasa al pedido nuevo?</h3>' + d.lines.map(function (l) { return '<p class="cvd-edit-line"><span>' + escapeText(l.name) + ' <small>(tiene ' + l.qty + ' · ' + escapeText(l.unit) + ' ' + escapeText(d.currency) + ' c/u)</small></span><input type="number" min="0" max="' + l.qty + '" inputmode="numeric" data-split-line="' + l.itemId + '" data-unit="' + l.unit + '" value="0" aria-label="Unidades que pasan"></p>'; }).join("")
      + '<p class="cvd-edit-hint" data-split-sum></p>'
      + '<h3>Cliente del pedido nuevo</h3>'
      + '<div class="cvd-edit-two">' + editField("Nombre", "firstName", "", ' required maxlength="60"') + editField("Apellidos", "lastName", "", ' maxlength="60"') + '</div>'
      + editField("Teléfono", "phone", "", ' inputmode="tel" maxlength="30"' + (d.pickup ? "" : " required"))
      + (d.pickup ? '<p class="cvd-edit-hint">Recogida en tienda, como el pedido de antes.</p>'
        : editField("Dirección", "address", "", ' required maxlength="200"')
          + '<div class="cvd-edit-two">' + editField("Municipio", "municipality", "", ' maxlength="60" placeholder="Igual que el pedido de antes"') + editField("Reparto", "locality", d.locality, ' maxlength="80"') + '</div>'
          + '<p class="cvd-edit-hint">La mensajería del pedido nuevo se calcula con su municipio y reparto.</p>'
          + '<div class="cvd-edit-two"><label>Día de entrega<input type="date" name="deliveryDate" value="' + escapeText(d.date) + '" min="' + escapeText(d.minDate) + '" max="' + escapeText(d.maxDate) + '"></label><label>Franja<select name="deliveryWindow">' + windows.map(function (w) { return '<option value="' + w[0] + '">' + w[1] + "</option>"; }).join("") + '</select></label></div>')
      + '<label>Nota del pedido nuevo<textarea name="note" rows="2" maxlength="500"></textarea></label>'
      + '<p data-split-msg role="status" class="is-error"></p>'
      + '<div class="cvd-edit-buttons"><button value="cancel" formnovalidate>Volver</button><button id="cvd-split-submit" value="default">Dividir</button></div></form>';
    splitDialog.showModal();
  }
  function splitMoves() { return Array.prototype.map.call(splitDialog.querySelectorAll("[data-split-line]"), function (i) { return { itemId: Number(i.dataset.splitLine), qty: Math.max(0, parseInt(i.value, 10) || 0), unit: Number(i.dataset.unit) }; }).filter(function (m) { return m.qty > 0; }); }
  function splitMoney(n) { return (Math.round(n * 100) / 100).toFixed(2) + " " + (splitState ? splitState.currency : "USD"); }
  splitDialog.addEventListener("input", function (event) {
    if (!event.target.closest("[data-split-line]") || !splitState) return;
    var moved = splitMoves().reduce(function (t, m) { return t + m.qty * m.unit; }, 0);
    splitDialog.querySelector("[data-split-sum]").textContent = moved ? "Pedido nuevo: " + splitMoney(moved) + " · #" + splitState.number + " queda en " + splitMoney(splitState.total - moved) + " · Juntos: " + splitMoney(splitState.total) : "";
  });
  splitDialog.addEventListener("submit", async function (event) {
    if (event.submitter && event.submitter.value === "cancel") return;
    event.preventDefault();
    var f = event.target, msg = splitDialog.querySelector("[data-split-msg]"), submit = document.getElementById("cvd-split-submit");
    var moves = splitMoves();
    msg.textContent = "";
    if (!moves.length) { msg.textContent = "Pon cuántas unidades pasan al pedido nuevo."; return; }
    var to = { firstName: f.elements.firstName.value, lastName: f.elements.lastName.value, phone: f.elements.phone.value, note: f.elements.note.value };
    if (f.elements.address) { to.address = f.elements.address.value; to.municipality = f.elements.municipality.value; to.locality = f.elements.locality.value; to.deliveryDate = f.elements.deliveryDate.value; to.deliveryWindow = f.elements.deliveryWindow.value; }
    var moved = moves.reduce(function (t, m) { return t + m.qty * m.unit; }, 0);
    if (!window.confirm("¿Dividir el pedido #" + splitState.number + "?\n\n• Pedido nuevo para " + to.firstName + ": " + splitMoney(moved) + "\n• #" + splitState.number + " queda en " + splitMoney(splitState.total - moved) + "\n• Juntos: " + splitMoney(splitState.total) + " (igual que ahora)\n\nNo se avisa al cliente.")) return;
    submit.disabled = true;
    try {
      var r = await api(cvdSales.url + "/" + splitState.id + "/split", { method: "POST", body: JSON.stringify({ requestId: splitState.request, lines: moves.map(function (m) { return { itemId: m.itemId, qty: m.qty }; }), to: to }) });
      splitDialog.close(); await load();
      message.className = ""; message.textContent = r.message || "Pedido dividido.";
    } catch (error) { msg.textContent = error.message; }
    finally { submit.disabled = false; }
  });

  document.getElementById("cvd-money-form").addEventListener("submit", async function (event) {
    if (event.submitter && event.submitter.value === "cancel") return;
    event.preventDefault(); var submit = document.getElementById("cvd-money-submit"); submit.disabled = true;
    var pickup = document.getElementById("cvd-money-pickup").value === "1";
    var moneyUrl = cvdSales.url + "/" + document.getElementById("cvd-money-order").value + "/status";
    var moneyBody = { status: "delivered", collectionMethod: document.getElementById("cvd-money-method").value, collectedUsd: document.getElementById("cvd-money-usd").value, collectedCup: document.getElementById("cvd-money-cup").value, collectionNote: document.getElementById("cvd-money-note").value, collectionAccount: moneyAccount ? moneyAccount.value : "", collectionReference: moneyReference ? moneyReference.value : "", collectionCardLabel: document.getElementById("cvd-money-card-label").value, collectionCardLast4: document.getElementById("cvd-money-card-last4").value, collectionSaveCard: document.getElementById("cvd-money-save-card").checked, moneyConfirmed: document.getElementById("cvd-money-confirmed").checked, handoverConfirmed: pickup ? document.getElementById("cvd-handover-confirmed").checked : false };
    // 3.14.76 (Ernesto 28-oct): si Core pregunta «¿Lo recibiste hoy?» (entrega de otro día), se contesta y se reenvía.
    // 3.14.140 (Nana 4-nov, #6086 #6067 #6064 #6077): si cash-day.js no cargó, la pregunta salía como error rojo y el
    // pedido no se cerraba nunca. Ahora se contesta igual con las ventanas del móvil.
    function askCashDayPlain(d) {
      d = d || {};
      var why = d.delivered_day ? "Este pedido se entregó el " + d.delivered_day + "." : "";
      if (window.confirm("¿Lo recibiste hoy?\n" + why + "\n\nAceptar = sí, entró hoy · Cancelar = no, entró otro día")) return { cashReceivedToday: "yes", cashReceivedDay: d.today || "" };
      var day = window.prompt("¿Qué día entró el dinero a la tienda? (AAAA-MM-DD)", d.delivered_day || "");
      return day === null ? null : { cashReceivedToday: "no", cashReceivedDay: String(day).trim() };
    }
    try {
      try { await api(moneyUrl, { method: "POST", body: JSON.stringify(moneyBody) }); }
      catch (asked) {
        if (asked.code !== "cvd_cash_day_question") throw asked;
        var reply = window.cvdCashDay ? await window.cvdCashDay.ask(asked.data && asked.data.data) : askCashDayPlain(asked.data && asked.data.data);
        if (!reply) { message.className = ""; message.textContent = "No se guardó: falta decir si el dinero entró hoy."; return; }
        await api(moneyUrl, { method: "POST", body: JSON.stringify(Object.assign({}, moneyBody, reply)) });
      }
      moneyDialog.close(); event.target.reset(); syncMoneyAccount(); document.getElementById("cvd-money-pickup").value = "0"; await load(); message.className = ""; message.textContent = "Pedido cerrado: ahora está en «Cerrados»."; }
    catch (error) { message.textContent = error.message; message.className = "is-error"; }
    finally { submit.disabled = false; }
  });

  function stopScanner() { if (stream) stream.getTracks().forEach(function (track) { track.stop(); }); stream = null; scanner.hidden = true; }
  document.getElementById("cvd-scan-order").addEventListener("click", async function () {
    if (stream) return stopScanner();
    if (!("BarcodeDetector" in window) || !navigator.mediaDevices) { message.textContent = "Este navegador no admite escaneo. Escribe el número del pedido."; return; }
    try { var detector = new BarcodeDetector({ formats: ["qr_code", "code_128"] }); stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: "environment" } }, audio: false }); scanner.srcObject = stream; scanner.hidden = false; await scanner.play(); var detect = async function () { if (!stream) return; var codes = await detector.detect(scanner); if (codes.length) { var match = codes[0].rawValue.match(/(?:[A-Z]{2,6}-PEDIDO-)?(\d+)/i); if (match) { search.value = match[1]; stopScanner(); load(); return; } } setTimeout(detect, 220); }; detect(); }
    catch (error) { stopScanner(); message.textContent = "No se pudo abrir la cámara."; }
  });
  // Un estado del filtro elige su pestaña: «Completados»/«Cancelados» → Cerrados; los demás → Pendientes.
  function syncViewToFilter() { if (filter.value) setView(isClosed(filter.value) ? "closed" : "open"); }
  filter.addEventListener("change", function () { syncViewToFilter(); load(); });
  summary.addEventListener("click", function (event) { var card=event.target.closest('[data-summary-status]'); if(!card)return; filter.value=card.dataset.summaryStatus; syncViewToFilter(); load(); document.getElementById('cvd-sales-list').scrollIntoView({behavior:'smooth',block:'start'}); });
  if (views) views.addEventListener("click", function (event) {
    var tab = event.target.closest("[data-sales-view]"); if (!tab || tab.dataset.salesView === view) return;
    setView(tab.dataset.salesView);
    // Un filtro de la otra pestaña (p. ej. «Completados» al volver a Pendientes) se quita.
    if (filter.value && isClosed(filter.value) !== (view === "closed")) { filter.value = ""; load(); return; }
    if (lastData) paint(lastData); else load(); // cambia al instante; el refresco automático trae lo nuevo
  });
  document.getElementById("cvd-sales-refresh").addEventListener("click", load);
  search.addEventListener("keydown", function (event) { if (event.key === "Enter") load(); });
  var query = new URLSearchParams(location.search);
  var requestedOrder = query.get("cvd_order") || query.get("order");
  if (requestedOrder) search.value = requestedOrder;
  load();
  window.setInterval(function(){ if(!document.hidden)load(); },8000);
  document.addEventListener("visibilitychange", function () { if (!document.hidden) load(); });
  window.addEventListener("pagehide", stopScanner);
})();