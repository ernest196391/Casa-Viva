(() => {
  const esc = (text) => String(text).replace(/[&<>"']/g, (c) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
  })[c]);
  const format = new Intl.NumberFormat("es-CU");
  const cup = (value) => format.format(value) + " CUP";

  function create({ admin = false, request, onChange }) {
    const element = document.createElement("section");
    element.className = "palla-cash";
    element.innerHTML = '<h2>Mensajería pendiente por entregar (Pa’llá)</h2>'
      + '<div class="palla-cash__filters"><label>Mensajero <select></select></label>'
      + (admin ? '<label><input type="checkbox"> Ver pagos y abonos previos</label>' : "")
      + '</div><p role="status" class="palla-cash__status"></p><ul class="palla-cash__list"></ul>';
    const picker = element.querySelector("select");
    const showHistory = element.querySelector("input");
    const status = element.querySelector("[role=status]");
    const list = element.querySelector("ul");
    let rows = [], pending = null, busy = false, snapshot = null;

    function draw() {
      const focus = list.contains(document.activeElement) ? document.activeElement.dataset.id : "";
      const visible = rows.filter((row) => (row.canReceive || (showHistory && showHistory.checked))
        && (!picker.value || picker.value === String(row.user)));
      const users = new Map(rows.map((row) => [row.user, row.name]));
      const selected = picker.value;
      picker.innerHTML = '<option value="">Todos</option>' + [...users].sort((a, b) => a[1].localeCompare(b[1], "es"))
        .map(([id, name]) => '<option value="' + esc(id) + '">' + esc(name) + '</option>').join("");
      if (users.has(Number(selected))) picker.value = selected;
      list.innerHTML = visible.length ? visible.map((row) => {
        const detail = row.cash ? ' · Efectivo ' + cup(row.cash)
          : row.due > 0 && row.due < row.part ? ' · Quedan ' + cup(row.due) : "";
        const action = row.canReceive ? "receive" : admin && row.cash ? "undo" : "";
        const label = action === "undo" ? "Deshacer" : admin ? "Pagado" : "Recibido";
        return '<li><div><strong>#' + esc(row.number) + ' · ' + esc(row.name) + '</strong>'
          + '<div>' + esc(row.date) + ' · ' + esc(row.status + detail) + '</div>'
          + (row.receivedBy ? '<div>Recibió ' + esc(row.receivedBy) + ' · ' + esc(row.receivedAt) + '</div>' : '') + '</div>'
          + '<div class="palla-cash__action"><strong>' + esc(cup(row.part)) + '</strong>'
          + (action ? '<button type="button" data-id="' + esc(row.id) + '" data-action="' + action + '"'
            + ' aria-label="' + esc(label + ' pedido ' + row.number) + '"' + (busy ? ' disabled' : '') + '>' + label + '</button>' : '')
          + '</div></li>';
      }).join("") : '<li>' + (pending && snapshot === null ? 'Cargando carreras…' : 'No hay carreras en esta vista.') + '</li>';
      if (focus) {
        const next = Array.from(list.querySelectorAll("button")).find((button) => button.dataset.id === focus);
        if (next && !next.disabled) next.focus();
      }
    }

    function refresh() {
      if (pending || busy) return;
      pending = request().then((data) => {
        const fresh = JSON.stringify(data.rows);
        if (fresh !== snapshot) {
          const alreadyLoaded = snapshot !== null;
          rows = data.rows;
          snapshot = fresh;
          draw();
          if (alreadyLoaded && onChange) onChange();
        }
      }).catch((err) => {
        status.textContent = err.message || "No se pudo cargar el libro de cuentas.";
      }).finally(() => {
        pending = null;
        if (snapshot === null) draw();
      });
    }

    picker.addEventListener("change", draw);
    if (showHistory) showHistory.addEventListener("change", draw);
    list.addEventListener("click", async (event) => {
      const button = event.target.closest("button[data-action]");
      if (!button || busy) return;
      const row = rows.find((x) => String(x.id) === button.dataset.id);
      if (!row) return;
      const action = button.dataset.action;
      const question = action === "undo"
        ? "¿Deshacer el cobro del pedido #" + row.number + " por " + cup(row.cash) + "?"
        : "¿Recibiste " + cup(row.due) + " en efectivo de " + row.name + " por el pedido #" + row.number + "?";
      if (!window.confirm(question)) return;
      busy = true;
      status.textContent = "Guardando…";
      list.querySelectorAll("button").forEach((item) => { item.disabled = true; });
      try {
        const result = await request({ method: "POST", body: { action, id: row.id, revision: row.revision, user: row.user, due: row.due } });
        status.textContent = result.message;
        rows = rows.filter((item) => item.id !== row.id);
        if (admin && onChange) onChange();
      } catch (err) {
        status.textContent = err.message || "No se pudo guardar el cobro.";
      } finally {
        await pending;
        busy = false;
        draw();
        refresh();
      }
    });
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden && element.isConnected) refresh();
    });
    window.setInterval(() => {
      if (!document.hidden && element.isConnected) refresh();
    }, 10000);
    refresh();
    draw();
    return { element, refresh };
  }

  window.CVDPallaCash = { create };
  document.querySelectorAll("[data-palla-store-cash]").forEach((slot) => {
    const request = async (opts = {}) => {
      const response = await fetch(slot.dataset.pallaStoreCash, {
        method: opts.method || "GET", credentials: "same-origin", cache: "no-store",
        headers: { "X-WP-Nonce": slot.dataset.nonce, "Content-Type": "application/json" },
        body: opts.body ? JSON.stringify(opts.body) : undefined,
      });
      const data = await response.json();
      if (!response.ok || !data.ok) throw new Error(data.message || "No se pudo completar el cobro.");
      return data;
    };
    slot.append(create({ request }).element);
  });
})();
