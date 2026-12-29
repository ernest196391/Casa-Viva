/* Casa Viva · Inventario Zayri — Cliente móvil conectado a WooCommerce */
(function () {
  'use strict';

  const cfg = window.cvzConfig || {};
  const state = {
    items: [],
    filter: 'own',
    query: '',
    currentId: null,
    scannedSource: false,
    saving: false,
    stream: null,
    scanRaf: 0,
    dailyGoal: cfg.dailyGoal || 30,
  };

  const $ = (id) => document.getElementById(id);

  // ==================== API ====================
  async function api(path, opts = {}) {
    const res = await fetch(cfg.apiBase + path, {
      credentials: 'same-origin',
      headers: {
        'X-WP-Nonce': cfg.nonce || '',
        ...(opts.body ? { 'Content-Type': 'application/json' } : {}),
      },
      ...opts,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.message || 'No se pudo completar la operación.');
    }
    return data;
  }

  let toastTimer = 0;
  function toast(msg) {
    const el = $('cvz-toast');
    if (!el) return;
    el.textContent = msg;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.hidden = true; }, 2400);
  }

  function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
  }

  // ==================== FILTROS Y PROGRESO ====================
  function getFilteredItems() {
    let list = state.items.slice();

    if (state.filter === 'top') {
      list.sort((a, b) => (b.total_sales - a.total_sales) || (b.id - a.id));
      const withSales = list.filter((p) => p.total_sales > 0);
      list = withSales.length ? withSales.slice(0, 40) : list.slice(0, 25);
    } else if (state.filter === 'no_dims') {
      list = list.filter((p) => !p.has_dims);
    } else if (state.filter === 'out_of_stock') {
      list = list.filter((p) => p.out_of_stock);
    }

    const q = state.query.trim().toLowerCase();
    if (q) {
      list = list.filter((p) =>
        (p.name || '').toLowerCase().includes(q) ||
        (p.sku || '').toLowerCase().includes(q) ||
        (p.inventory_code || '').toLowerCase().includes(q) ||
        String(p.id) === q
      );
    }

    return list;
  }

  function updateProgress() {
    const totalOwn = state.items.length;
    const checked = state.items.filter((p) => p.checked_today).length;
    let goal = Math.min(state.dailyGoal, Math.max(1, totalOwn));
    if (checked > goal) goal = totalOwn;
    const left = Math.max(0, goal - checked);
    const pct = Math.min(100, Math.round((checked / Math.max(1, goal)) * 100));

    const ownBadge = $('cvz-count-own');
    if (ownBadge) ownBadge.textContent = totalOwn ? '(' + totalOwn + ')' : '';

    $('cvz-prog-done').textContent = checked + ' de ' + goal;
    $('cvz-prog-left').textContent = left === 0 ? 'Meta completada' : 'Quedan ' + left;
    $('cvz-prog-bar').style.width = pct + '%';
    $('cvz-detail-prog').textContent = checked + ' de ' + goal + ' hoy';
  }

  // ==================== PANTALLA 1: LISTA ====================
  function renderList() {
    updateProgress();
    const wrap = $('cvz-list');
    const items = getFilteredItems();

    if (!items.length) {
      wrap.innerHTML = '<div class="cvz-empty">No hay productos que coincidan con este filtro.</div>';
      return;
    }

    const html = items.map((p) => {
      const skuText = p.sku ? esc(p.sku) : 'Sin SKU';
      const stockDisp = p.stock === null ? '—' : String(p.stock);
      const imgHtml = p.image
        ? '<img src="' + esc(p.image) + '" alt="" loading="lazy">'
        : '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>';

      let badgeHtml = '';
      if (p.checked_today) {
        badgeHtml += '<span class="cvz-badge cvz-badge-ok">Verificado hoy</span>';
      } else if (!p.has_dims) {
        badgeHtml += '<span class="cvz-badge cvz-badge-warn">Falta medir</span>';
      }
      if (p.out_of_stock) {
        badgeHtml += '<span class="cvz-badge cvz-badge-err">Agotado</span>';
      }
      if (!p.visible) {
        badgeHtml += '<span class="cvz-badge cvz-badge-soft">Oculto</span>';
      }

      return (
        '<article class="cvz-item" data-id="' + p.id + '">' +
          '<div class="cvz-thumb">' + imgHtml + '</div>' +
          '<div class="cvz-item-body">' +
            '<div class="cvz-sku">' + skuText + '</div>' +
            '<div class="cvz-item-title">' + esc(p.name) + '</div>' +
            (badgeHtml ? '<div class="cvz-badges">' + badgeHtml + '</div>' : '') +
          '</div>' +
          '<div class="cvz-stepper" data-stepper="' + p.id + '">' +
            '<button type="button" class="cvz-step-btn" data-delta="-1" aria-label="Restar 1">−</button>' +
            '<span class="cvz-step-val">' + esc(stockDisp) + '</span>' +
            '<button type="button" class="cvz-step-btn" data-delta="1" aria-label="Sumar 1">+</button>' +
          '</div>' +
        '</article>'
      );
    }).join('');

    wrap.innerHTML = html;
  }

  function upsertItem(updated) {
    const idx = state.items.findIndex((p) => p.id === updated.id);
    if (idx >= 0) {
      state.items[idx] = updated;
    } else {
      state.items.unshift(updated);
    }
  }

  async function quickAdjustStock(id, delta) {
    const item = state.items.find((p) => p.id === id);
    if (!item) return;
    const prev = item.stock === null ? 0 : item.stock;
    const next = Math.max(0, prev + delta);
    if (next === prev && item.stock !== null) return;

    item.stock = next;
    item.out_of_stock = next <= 0;
    renderList();

    try {
      const res = await api('/stock', {
        method: 'POST',
        body: JSON.stringify({ id, stock: next }),
      });
      if (res.product) {
        upsertItem(res.product);
        renderList();
      }
      toast('Stock guardado: ' + next);
    } catch (err) {
      item.stock = prev;
      renderList();
      toast(err.message || 'Error al guardar stock');
    }
  }

  // ==================== PANTALLA 2: FICHA ====================
  function openDetail(product, fromScan = false) {
    state.currentId = product.id;
    state.scannedSource = fromScan;

    const thumb = $('cvz-f-thumb');
    thumb.innerHTML = product.image
      ? '<img src="' + esc(product.image) + '" alt="">'
      : '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>';

    $('cvz-f-sku').textContent = (product.sku || 'Sin SKU') + ' · ' + (product.is_own ? 'Tienda propia' : 'Catálogo');
    $('cvz-f-title').textContent = product.name;

    const parts = [];
    if (fromScan) parts.push('QR escaneado');
    if (product.has_dims) {
      parts.push(product.length + '×' + product.width + '×' + product.height + ' cm');
    } else {
      parts.push('Sin medidas aún');
    }
    if (product.checked_today) parts.push('Verificado hoy');
    $('cvz-f-sub').textContent = parts.join(' · ');

    $('cvz-f-stock').value = product.stock === null ? '0' : String(product.stock);
    $('cvz-f-visible').checked = !!product.visible;

    const sz = product.shipping_size || 'estandar';
    document.querySelectorAll('#cvz-f-size .cvz-seg-btn').forEach((btn) => {
      btn.classList.toggle('is-active', btn.dataset.size === sz);
    });

    $('cvz-f-length').value = product.length || '';
    $('cvz-f-width').value = product.width || '';
    $('cvz-f-height').value = product.height || '';
    $('cvz-f-weight').value = product.weight || '';
    $('cvz-f-note').value = product.note || '';

    updateProgress();
    $('cvz-screen-list').hidden = true;
    $('cvz-screen-detail').hidden = false;
    window.scrollTo({ top: 0, behavior: 'instant' });
  }

  function closeDetail() {
    state.currentId = null;
    $('cvz-screen-detail').hidden = true;
    $('cvz-screen-list').hidden = false;
    renderList();
  }

  function getSelectedSize() {
    const active = document.querySelector('#cvz-f-size .cvz-seg-btn.is-active');
    return active ? active.dataset.size : 'estandar';
  }

  async function saveAndNext() {
    if (state.saving || !state.currentId) return;
    state.saving = true;
    const btn = $('cvz-f-save');
    const oldText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Guardando…';

    const stockVal = Math.max(0, parseInt($('cvz-f-stock').value || '0', 10) || 0);
    const payload = {
      id: state.currentId,
      stock: stockVal,
      visible: $('cvz-f-visible').checked,
      shipping_size: getSelectedSize(),
      length: $('cvz-f-length').value.trim(),
      width: $('cvz-f-width').value.trim(),
      height: $('cvz-f-height').value.trim(),
      weight: $('cvz-f-weight').value.trim(),
      note: $('cvz-f-note').value.trim(),
    };

    try {
      const res = await api('/save', {
        method: 'POST',
        body: JSON.stringify(payload),
      });
      if (res.product) {
        upsertItem(res.product);
      }
      updateProgress();

      // Buscar siguiente producto pendiente en la lista actual.
      const filtered = getFilteredItems();
      const curIdx = filtered.findIndex((p) => p.id === state.currentId);
      let nextProd = null;
      for (let i = curIdx + 1; i < filtered.length; i++) {
        if (!filtered[i].checked_today) { nextProd = filtered[i]; break; }
      }
      if (!nextProd) {
        nextProd = filtered.find((p) => p.id !== state.currentId && !p.checked_today) || null;
      }

      if (nextProd) {
        toast('Guardado · Siguiente producto');
        openDetail(nextProd, false);
      } else {
        toast('Guardado · Lista revisada');
        closeDetail();
      }
    } catch (err) {
      toast(err.message || 'No se pudo guardar');
    } finally {
      state.saving = false;
      btn.disabled = false;
      btn.textContent = oldText;
    }
  }

  // ==================== ESCANEAR QR ====================
  function stopCamera() {
    if (state.scanRaf) {
      cancelAnimationFrame(state.scanRaf);
      state.scanRaf = 0;
    }
    if (state.stream) {
      state.stream.getTracks().forEach((t) => t.stop());
      state.stream = null;
    }
    const video = $('cvz-cam-video');
    if (video) video.srcObject = null;
  }

  async function openScanner() {
    const modal = $('cvz-scan-modal');
    const status = $('cvz-cam-status');
    const camBox = $('cvz-cam-box');
    modal.hidden = false;
    $('cvz-manual-code').value = '';
    status.textContent = 'Abriendo cámara del móvil…';
    camBox.hidden = false;

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      camBox.hidden = true;
      status.textContent = 'Este navegador no abre la cámara aquí. Escribe el SKU o ID abajo.';
      $('cvz-manual-code').focus();
      return;
    }

    try {
      const stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' } },
        audio: false,
      });
      state.stream = stream;
      const video = $('cvz-cam-video');
      video.srcObject = stream;
      await video.play();

      if ('BarcodeDetector' in window) {
        status.textContent = 'Apunta la cámara del móvil al código QR de la etiqueta.';
        const detector = new window.BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13', 'ean_8'] });
        const tick = async () => {
          if (!state.stream) return;
          try {
            const codes = await detector.detect(video);
            if (codes && codes.length && codes[0].rawValue) {
              const raw = codes[0].rawValue.trim();
              closeScanner();
              await lookupAndOpen(raw);
              return;
            }
          } catch (_) {}
          state.scanRaf = requestAnimationFrame(tick);
        };
        state.scanRaf = requestAnimationFrame(tick);
      } else {
        status.textContent = 'Cámara activa (sin lector QR automático en este navegador). Escribe el SKU o ID abajo.';
      }
    } catch (_) {
      camBox.hidden = true;
      status.textContent = 'No se pudo acceder a la cámara. Escribe el SKU o ID abajo.';
      $('cvz-manual-code').focus();
    }
  }

  function closeScanner() {
    stopCamera();
    $('cvz-scan-modal').hidden = true;
  }

  async function lookupAndOpen(code) {
    const clean = (code || '').trim();
    if (!clean) return;

    // Primero buscar en memoria local para respuesta instantánea.
    const low = clean.toLowerCase();
    const local = state.items.find((p) =>
      (p.sku && p.sku.toLowerCase() === low) ||
      (p.inventory_code && p.inventory_code.toLowerCase() === low) ||
      String(p.id) === low ||
      ('id:' + p.id) === low
    );
    if (local) {
      openDetail(local, true);
      return;
    }

    try {
      toast('Buscando ' + clean + '…');
      const res = await api('/lookup?code=' + encodeURIComponent(clean));
      if (res.product) {
        upsertItem(res.product);
        openDetail(res.product, true);
      }
    } catch (err) {
      toast(err.message || 'Producto no encontrado');
    }
  }

  // ==================== GENERADOR QR SVG OFFLINE (QR Model 2, ECC M) ====================
  const QR = (function () {
    const EXP = new Uint8Array(512);
    const LOG = new Uint8Array(256);
    let x = 1;
    for (let i = 0; i < 255; i++) {
      EXP[i] = x;
      LOG[x] = i;
      x <<= 1;
      if (x & 0x100) x ^= 0x11d;
    }
    for (let i = 255; i < 512; i++) EXP[i] = EXP[i - 255];

    function mul(a, b) { return (a === 0 || b === 0) ? 0 : EXP[LOG[a] + LOG[b]]; }

    function polyMul(p, q) {
      const r = new Uint8Array(p.length + q.length - 1);
      for (let i = 0; i < p.length; i++) {
        for (let j = 0; j < q.length; j++) r[i + j] ^= mul(p[i], q[j]);
      }
      return r;
    }

    function rsGen(deg) {
      let g = new Uint8Array([1]);
      for (let i = 0; i < deg; i++) g = polyMul(g, new Uint8Array([1, EXP[i]]));
      return g;
    }

    function rsEncode(data, eccLen) {
      const gen = rsGen(eccLen);
      const out = new Uint8Array(data.length + eccLen);
      out.set(data);
      for (let i = 0; i < data.length; i++) {
        const c = out[i];
        if (c !== 0) {
          for (let j = 0; j < gen.length; j++) out[i + j] ^= mul(gen[j], c);
        }
      }
      return out.slice(data.length);
    }

    // Versiones 1-4 nivel M (1 bloque cada una): [version, size, dataCodewords, eccCodewords, alignPos]
    const VERSIONS = [
      [1, 21, 16, 10, []],
      [2, 25, 28, 16, [6, 18]],
      [3, 29, 44, 26, [6, 22]],
      [4, 33, 64, 36, [6, 26]],
    ];

    function encode(text) {
      const bytes = Array.from(new TextEncoder().encode(text)).slice(0, 60);
      const spec = VERSIONS.find((v) => bytes.length + 2 <= v[2]) || VERSIONS[VERSIONS.length - 1];
      const [, size, dataCap, eccCap, align] = spec;

      // Bitstream: mode 0100 (byte), length 8 bits, data, terminator, pad
      const bits = [];
      const pushBits = (val, len) => { for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1); };
      pushBits(0b0100, 4);
      pushBits(bytes.length, 8);
      for (const b of bytes) pushBits(b, 8);
      for (let i = 0; i < 4 && bits.length < dataCap * 8; i++) bits.push(0);
      while (bits.length % 8 !== 0) bits.push(0);

      const cw = new Uint8Array(dataCap);
      let idx = 0;
      for (let i = 0; i < bits.length; i += 8) {
        let v = 0;
        for (let j = 0; j < 8; j++) v = (v << 1) | bits[i + j];
        cw[idx++] = v;
      }
      const pads = [0xec, 0x11];
      let pIdx = 0;
      while (idx < dataCap) cw[idx++] = pads[pIdx++ & 1];

      const ecc = rsEncode(cw, eccCap);
      const all = new Uint8Array(dataCap + eccCap);
      all.set(cw);
      all.set(ecc, dataCap);

      const m = Array.from({ length: size }, () => new Int8Array(size)); // 0 empty, 1 dark, -1 light
      const res = Array.from({ length: size }, () => new Uint8Array(size));

      const setMod = (r, c, dark, reserve) => {
        if (r < 0 || c < 0 || r >= size || c >= size) return;
        m[r][c] = dark ? 1 : -1;
        if (reserve) res[r][c] = 1;
      };

      const drawFinder = (r0, c0) => {
        for (let r = -1; r <= 7; r++) {
          for (let c = -1; c <= 7; c++) {
            const rr = r0 + r, cc = c0 + c;
            if (rr < 0 || cc < 0 || rr >= size || cc >= size) continue;
            const in7 = r >= 0 && r <= 6 && c >= 0 && c <= 6;
            const dark = in7 && (r === 0 || r === 6 || c === 0 || c === 6 || (r >= 2 && r <= 4 && c >= 2 && c <= 4));
            setMod(rr, cc, dark, true);
          }
        }
      };

      drawFinder(0, 0);
      drawFinder(0, size - 7);
      drawFinder(size - 7, 0);

      for (let i = 8; i < size - 8; i++) {
        setMod(6, i, i % 2 === 0, true);
        setMod(i, 6, i % 2 === 0, true);
      }

      if (align.length) {
        const c = align[align.length - 1];
        for (let dr = -2; dr <= 2; dr++) {
          for (let dc = -2; dc <= 2; dc++) {
            const dark = Math.max(Math.abs(dr), Math.abs(dc)) !== 1;
            setMod(c + dr, c + dc, dark, true);
          }
        }
      }

      // Reserve format areas + dark module
      for (let i = 0; i < 9; i++) { res[8][i] = 1; res[i][8] = 1; }
      for (let i = 0; i < 8; i++) { res[8][size - 1 - i] = 1; res[size - 1 - i][8] = 1; }
      setMod(size - 8, 8, true, true);

      // Place data bits with mask 0: (r + c) % 2 === 0
      let bitIdx = 0;
      let up = true;
      for (let col = size - 1; col > 0; col -= 2) {
        if (col === 6) col--;
        for (let step = 0; step < size; step++) {
          const r = up ? size - 1 - step : step;
          for (let dc = 0; dc < 2; dc++) {
            const c = col - dc;
            if (res[r][c]) continue;
            const byteIdx = bitIdx >> 3;
            const bit = byteIdx < all.length ? ((all[byteIdx] >> (7 - (bitIdx & 7))) & 1) : 0;
            bitIdx++;
            const masked = ((r + c) % 2 === 0) ? (bit ^ 1) : bit;
            setMod(r, c, masked === 1, false);
          }
        }
        up = !up;
      }

      // Format info for ECC M (00) + mask 0 (000) -> BCH + XOR 0x5412 = 0x5412
      const fmt = 0x5412;
      const fmtBit = (i) => ((fmt >> i) & 1) === 1;
      const coords1 = [
        [8,0],[8,1],[8,2],[8,3],[8,4],[8,5],[8,7],[8,8],
        [7,8],[5,8],[4,8],[3,8],[2,8],[1,8],[0,8]
      ];
      for (let i = 0; i < 15; i++) {
        setMod(coords1[i][0], coords1[i][1], fmtBit(14 - i), true);
      }
      for (let i = 0; i < 8; i++) setMod(8, size - 1 - i, fmtBit(i), true);
      for (let i = 0; i < 7; i++) setMod(size - 7 + i, 8, fmtBit(14 - i), true);

      const quiet = 3;
      const dim = size + quiet * 2;
      let path = '';
      for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
          if (m[r][c] === 1) path += 'M' + (c + quiet) + ' ' + (r + quiet) + 'h1v1h-1z';
        }
      }
      return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + dim + ' ' + dim + '" shape-rendering="crispEdges"><rect width="' + dim + '" height="' + dim + '" fill="#FFFFFF"/><path d="' + path + '" fill="#18181B"/></svg>';
    }

    return { encode };
  })();

  function openQrModal() {
    const product = state.items.find((p) => p.id === state.currentId);
    if (!product) return;
    const codeValue = product.sku ? product.sku : ('ID:' + product.id);
    const sizeLabels = { estandar: 'Estándar', grande: 'Grande', muy_grande: 'Muy grande' };
    const sz = sizeLabels[getSelectedSize()] || 'Estándar';

    $('cvz-qr-svg').innerHTML = QR.encode(codeValue);
    $('cvz-qr-sku').textContent = product.sku || ('ID ' + product.id);
    $('cvz-qr-name').textContent = product.name;
    $('cvz-qr-meta').textContent = 'ID #' + product.id + ' · Mensajería: ' + sz;
    $('cvz-qr-modal').hidden = false;
  }

  // ==================== EVENTOS ====================
  function bindEvents() {
    // Search
    const searchInput = $('cvz-search');
    const clearBtn = $('cvz-search-clear');
    searchInput.addEventListener('input', () => {
      state.query = searchInput.value;
      clearBtn.hidden = !state.query;
      renderList();
    });
    clearBtn.addEventListener('click', () => {
      searchInput.value = '';
      state.query = '';
      clearBtn.hidden = true;
      searchInput.focus();
      renderList();
    });

    // Filters
    document.querySelectorAll('.cvz-chip[data-filter]').forEach((chip) => {
      chip.addEventListener('click', () => {
        state.filter = chip.dataset.filter;
        document.querySelectorAll('.cvz-chip[data-filter]').forEach((c) => {
          c.classList.toggle('is-active', c === chip);
        });
        renderList();
      });
    });

    // List click delegation (stepper vs open detail)
    $('cvz-list').addEventListener('click', (e) => {
      const stepBtn = e.target.closest('.cvz-step-btn');
      if (stepBtn) {
        e.stopPropagation();
        const stepper = stepBtn.closest('.cvz-stepper');
        const id = parseInt(stepper.dataset.stepper, 10);
        const delta = parseInt(stepBtn.dataset.delta, 10);
        quickAdjustStock(id, delta);
        return;
      }
      const card = e.target.closest('.cvz-item');
      if (card) {
        const id = parseInt(card.dataset.id, 10);
        const product = state.items.find((p) => p.id === id);
        if (product) openDetail(product, false);
      }
    });

    // Detail screen
    $('cvz-detail-back').addEventListener('click', closeDetail);
    $('cvz-f-minus').addEventListener('click', () => {
      const el = $('cvz-f-stock');
      const v = Math.max(0, (parseInt(el.value || '0', 10) || 0) - 1);
      el.value = String(v);
    });
    $('cvz-f-plus').addEventListener('click', () => {
      const el = $('cvz-f-stock');
      const v = Math.max(0, (parseInt(el.value || '0', 10) || 0) + 1);
      el.value = String(v);
    });

    document.querySelectorAll('#cvz-f-size .cvz-seg-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('#cvz-f-size .cvz-seg-btn').forEach((b) => {
          b.classList.toggle('is-active', b === btn);
        });
      });
    });

    $('cvz-f-save').addEventListener('click', saveAndNext);
    $('cvz-f-print').addEventListener('click', openQrModal);

    // Scanner modal
    $('cvz-btn-scan').addEventListener('click', openScanner);
    $('cvz-scan-close').addEventListener('click', closeScanner);
    $('cvz-scan-modal').addEventListener('click', (e) => {
      if (e.target === $('cvz-scan-modal')) closeScanner();
    });
    $('cvz-manual-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const val = $('cvz-manual-code').value.trim();
      if (!val) return;
      closeScanner();
      await lookupAndOpen(val);
    });

    // QR Print modal
    $('cvz-qr-close').addEventListener('click', () => { $('cvz-qr-modal').hidden = true; });
    $('cvz-qr-modal').addEventListener('click', (e) => {
      if (e.target === $('cvz-qr-modal')) $('cvz-qr-modal').hidden = true;
    });
    $('cvz-qr-do-print').addEventListener('click', () => window.print());
  }

  async function init() {
    bindEvents();
    try {
      const data = await api('/list');
      state.items = Array.isArray(data.items) ? data.items : [];
      renderList();
    } catch (err) {
      $('cvz-list').innerHTML = '<div class="cvz-empty">' + esc(err.message || 'Error al cargar el inventario.') + '</div>';
    }
  }

  init();
})();
