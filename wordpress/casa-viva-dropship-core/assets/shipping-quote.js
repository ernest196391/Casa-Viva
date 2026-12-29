(() => {
  "use strict";
  const root = document.querySelector("[data-cvd-quote]");
  if (!root || !window.cvdShippingQuote) return;
  document.body.classList.add("cvd-quote-page");
  const municipality = root.querySelector("[data-quote-municipality]");
  const zone = root.querySelector("[data-quote-zone]");
  const submit = root.querySelector("[data-quote-submit]");
  const status = root.querySelector("[role=status]");
  const result = root.querySelector("[data-quote-result]");
  const breakdownEl = root.querySelector("[data-quote-breakdown]");
  const copy = root.querySelector("[data-quote-copy]");
  const share = root.querySelector("[data-quote-share]");
  const counts = { estandar: 1, grande: 0, muy_grande: 0 };
  let shareText = "";
  let hasResult = false;

  const fmtCup = (n) => String(Math.round(+n || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ".");

  function syncSteppers() {
    const total = counts.estandar + counts.grande + counts.muy_grande;
    for (const k of ["estandar", "grande", "muy_grande"]) {
      const el = root.querySelector(`[data-count="${k}"]`);
      if (el) el.textContent = String(counts[k]);
      const minus = root.querySelector(`[data-step="-1"][data-size="${k}"]`);
      if (minus) minus.disabled = counts[k] <= 0 || (total <= 1 && counts[k] === 1);
    }
  }

  root.querySelectorAll("[data-step]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const k = btn.dataset.size;
      const delta = Number(btn.dataset.step || 0);
      if (!k || !(k in counts)) return;
      const next = Math.max(0, Math.min(99, counts[k] + delta));
      const totalNext = counts.estandar + counts.grande + counts.muy_grande - counts[k] + next;
      if (totalNext < 1) return;
      counts[k] = next;
      syncSteppers();
      if (hasResult && municipality.value && zone.value) fetchQuote();
    });
  });
  syncSteppers();

  municipality.addEventListener("change", () => {
    zone.replaceChildren(Object.assign(document.createElement("option"), { value: "", textContent: "Selecciona zona o reparto" }));
    for (const name of window.cvdShippingQuote.localities[municipality.value] || []) zone.append(Object.assign(document.createElement("option"), { value: name, textContent: name }));
    zone.disabled = !municipality.value;
    result.hidden = true;
    hasResult = false;
    status.textContent = "";
  });

  zone.addEventListener("change", () => {
    if (municipality.value && zone.value) fetchQuote();
  });

  async function fetchQuote() {
    if (!municipality.value || !zone.value) {
      status.textContent = "Selecciona municipio y zona.";
      (!municipality.value ? municipality : zone).focus();
      return;
    }
    status.textContent = "Consultando…";
    submit.disabled = true;
    try {
      const params = new URLSearchParams({
        municipality: municipality.value,
        zone: zone.value,
        estandar: String(counts.estandar),
        grande: String(counts.grande),
        muy_grande: String(counts.muy_grande),
      });
      const response = await fetch(`${window.cvdShippingQuote.endpoint}?${params.toString()}`, { credentials: "same-origin" });
      const quote = await response.json();
      if (!response.ok) throw new Error("No se pudo consultar. Reintenta.");
      const official = quote.official && quote.feeCup > 0;
      root.querySelector("[data-quote-kind]").textContent = official ? "Tarifa oficial" : "Requiere confirmación";
      root.querySelector("[data-quote-price]").textContent = official ? `${fmtCup(quote.feeCup)} CUP` : "Por confirmar";
      root.querySelector("[data-quote-route]").textContent = quote.destination || "Destino sin definir";
      if (breakdownEl) {
        if (official && quote.breakdown) {
          breakdownEl.textContent = quote.breakdown;
          breakdownEl.hidden = false;
        } else {
          breakdownEl.textContent = "";
          breakdownEl.hidden = true;
        }
      }
      shareText = official
        ? `Mensajería a ${quote.destination}: ${fmtCup(quote.feeCup)} CUP` + (quote.breakdown ? ` (${quote.breakdown})` : "")
        : `Mensajería a ${quote.destination}: requiere confirmación`;
      result.hidden = false;
      hasResult = true;
      status.textContent = official ? "" : "Esta ruta todavía no tiene una tarifa definida.";
    } catch (error) {
      status.textContent = error instanceof Error ? error.message : "No se pudo consultar. Reintenta.";
    } finally {
      submit.disabled = false;
    }
  }

  submit.addEventListener("click", fetchQuote);

  async function copyQuote(button) {
    if (!shareText) return;
    try {
      await navigator.clipboard.writeText(shareText);
      const previous = button.textContent;
      button.textContent = "Copiado";
      window.setTimeout(() => { button.textContent = previous; }, 1400);
    } catch {
      status.textContent = "No se pudo copiar.";
    }
  }

  copy.addEventListener("click", () => copyQuote(copy));
  share.addEventListener("click", async () => {
    if (!shareText) return;
    try {
      if (navigator.share) await navigator.share({ title: "Tarifa de mensajería", text: shareText });
      else await copyQuote(share);
    } catch (error) {
      if (error?.name !== "AbortError") status.textContent = "No se pudo compartir.";
    }
  });
})();
