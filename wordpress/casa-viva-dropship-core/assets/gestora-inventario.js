(function(){
  'use strict';
  var cfg = window.cvgaInventario;
  if(!cfg || !cfg.base) return;

  var sec = document.getElementById('cv2-inv-section');
  if(!sec) return;

  var state = {
    loaded: false,
    loading: false,
    products: [],
    categories: [],
    stats: { own_count: 0, verified_today: 0, daily_goal: 30, remaining: 30 },
    filter: 'own',
    query: '',
    currentId: null,
    scannedSource: false,
    shipSize: 'estandar',
    createType: 'simple',
    createShipSize: 'estandar',
    createPhotoFile: null,
    canManagePrices: false,
    priceInitial: '',
    varPricesDiffer: false,
    scrollY: 0,
    stream: null,
    scanTimer: null
  };

  var $ = function(id){ return document.getElementById(id); };
  var elListScreen   = $('cv2-inv-list-screen');
  var elDetailScreen = $('cv2-inv-detail-screen');
  var elCreateScreen = $('cv2-inv-create-screen');
  var elList         = $('cv2-inv-list');
  var elSearch       = $('cv2-inv-search');
  var elCntOwn       = $('cv2-inv-cnt-own');
  var elProgDone     = $('cv2-inv-prog-done');
  var elProgRem      = $('cv2-inv-prog-rem');
  var elBarFill      = $('cv2-inv-bar-fill');
  var elDetailProg   = $('cv2-inv-detail-prog');
  var elToast        = $('cv2-inv-toast');

  var toastTimer = null;
  function toast(msg){
    if(!elToast) return;
    elToast.textContent = msg;
    elToast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function(){ elToast.hidden = true; }, 2400);
  }

  function norm(s){
    return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }

  function esc(s){
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function api(path, opts){
    opts = opts || {};
    var headers = Object.assign({ 'X-WP-Nonce': cfg.nonce }, opts.headers || {});
    var isForm = (typeof FormData !== 'undefined' && opts.body instanceof FormData);
    if(opts.body && !isForm && typeof opts.body !== 'string'){
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    return fetch(cfg.base + path, Object.assign({}, opts, { headers: headers, credentials: 'same-origin' }))
      .then(function(r){ return r.json().then(function(d){ if(!r.ok) throw new Error(d.message || 'Error de conexión'); return d; }); });
  }

  function sizeLabel(code){
    if(code === 'grande') return 'Grande';
    if(code === 'muy_grande') return 'Muy grande';
    return 'Estándar';
  }

  function recalcStats(){
    var verified = 0;
    for(var i = 0; i < state.products.length; i++){
      if(state.products[i].verified_today) verified++;
    }
    var own = state.products.length;
    var goal = Math.min(30, Math.max(1, own));
    var rem = Math.max(0, goal - verified);
    state.stats = { own_count: own, verified_today: verified, daily_goal: goal, remaining: rem };
    if(elCntOwn) elCntOwn.textContent = '(' + own + ')';
    if(elProgDone) elProgDone.textContent = verified + ' de ' + goal;
    if(elProgRem) elProgRem.textContent = rem > 0 ? ('Quedan ' + rem) : 'Meta de hoy lista';
    if(elDetailProg) elDetailProg.textContent = verified + ' de ' + goal + ' hoy';
    if(elBarFill) elBarFill.style.width = Math.min(100, Math.round((verified / goal) * 100)) + '%';
  }

  function getFiltered(){
    var q = norm(state.query.trim());
    var out = [];
    for(var i = 0; i < state.products.length; i++){
      var p = state.products[i];
      if(state.filter === 'no_dims' && p.has_dimensions) continue;
      if(state.filter === 'oos' && !p.is_oos) continue;
      if(q){
        var hay = norm(p.name + ' ' + p.sku + ' ' + p.inventory_code + ' ' + p.id);
        if(hay.indexOf(q) === -1) continue;
      }
      out.push(p);
    }
    if(state.filter === 'top'){
      out.sort(function(a, b){ return (b.total_sales || 0) - (a.total_sales || 0); });
    }
    return out;
  }

  function formatOrderIds(orders){
    if(!orders || !orders.length) return '';
    return orders.map(function(o){ return '#' + o.id; }).join(', ');
  }

  function pillHtml(p){
    var pills = [];
    if(!p.has_price){
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-draft">Pendiente de precio</span>');
    } else if(p.verified_today){
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-ok">Verificado hoy</span>');
    } else if(p.is_oos){
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-oos">Agotado</span>');
    } else if(!p.is_published){
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-muted">Oculto</span>');
    } else if(!p.has_dimensions){
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-warn">Falta medir</span>');
    } else {
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-muted">Pendiente</span>');
    }
    if(p.reserved_total && p.reserved_total > 0){
      var ids = formatOrderIds(p.reserved_orders);
      pills.push('<span class="cv2-inv-pill cv2-inv-pill-res">' + p.reserved_total + ' reserv.' + (ids ? ' (' + esc(ids) + ')' : '') + '</span>');
    }
    return '<div class="cv2-inv-pills-row">' + pills.join('') + '</div>';
  }

  function renderList(){
    var items = getFiltered();
    if(!items.length){
      elList.innerHTML = '<div class="cv2-inv-empty">No hay productos con ese filtro.</div>';
      return;
    }
    var html = [];
    for(var i = 0; i < items.length; i++){
      var p = items[i];
      var skuLabel = p.sku ? esc(p.sku) : 'Sin SKU';
      var physVal = (p.physical_stock !== null && p.physical_stock !== undefined) ? p.physical_stock : p.stock;
      var stockLabel = (physVal === null || physVal === undefined) ? '—' : String(physVal);
      html.push(
        '<div class="cv2-inv-item" data-inv-id="' + p.id + '">' +
          '<div class="cv2-inv-thumb" data-open-id="' + p.id + '">' +
            (p.image ? '<img src="' + esc(p.image) + '" alt="" loading="lazy">' : '') +
          '</div>' +
          '<div class="cv2-inv-mid" data-open-id="' + p.id + '">' +
            '<div class="cv2-inv-sku">' + skuLabel + '</div>' +
            '<div class="cv2-inv-name">' + esc(p.name) + '</div>' +
            pillHtml(p) +
          '</div>' +
          '<div class="cv2-inv-stepper">' +
            '<button type="button" class="cv2-inv-step-btn" data-step="-1" data-pid="' + p.id + '" aria-label="Restar 1">−</button>' +
            '<span class="cv2-inv-step-val" data-val-pid="' + p.id + '">' + stockLabel + '</span>' +
            '<button type="button" class="cv2-inv-step-btn" data-step="1" data-pid="' + p.id + '" aria-label="Sumar 1">+</button>' +
          '</div>' +
        '</div>'
      );
    }
    elList.innerHTML = html.join('');
  }

  function findById(id){
    for(var i = 0; i < state.products.length; i++){
      if(state.products[i].id === id) return state.products[i];
    }
    return null;
  }

  function replaceProduct(updated){
    for(var i = 0; i < state.products.length; i++){
      if(state.products[i].id === updated.id){
        state.products[i] = updated;
        return;
      }
    }
    state.products.unshift(updated);
  }

  var quickTimers = {};
  function quickAdjust(pid, delta){
    var p = findById(pid);
    if(!p) return;
    if(p.is_variable && p.variations && p.variations.length){
      openDetail(pid, false);
      toast('Ajusta cada variante en la ficha');
      return;
    }
    var cur = (p.physical_stock !== null && p.physical_stock !== undefined) ? Number(p.physical_stock) : Number(p.stock || 0);
    var next = Math.max(0, cur + delta);
    p.physical_stock = next;
    p.stock = next;
    var webNext = Math.max(0, next - Number(p.reserved_reduced || 0));
    p.web_stock = webNext;
    p.is_oos = webNext <= 0;
    var valEl = elList.querySelector('[data-val-pid="' + pid + '"]');
    if(valEl) valEl.textContent = String(next);

    clearTimeout(quickTimers[pid]);
    quickTimers[pid] = setTimeout(function(){
      api('quick-stock', { method: 'POST', body: { product_id: pid, physical_stock: next } })
        .then(function(res){
          if(res && res.product){
            replaceProduct(res.product);
            recalcStats();
            renderList();
            if(res.product.reserved_reduced > 0){
              toast('Tienda: ' + res.product.physical_stock + ' · Web: ' + res.product.web_stock);
            } else {
              toast('Stock guardado: ' + res.product.web_stock);
            }
          }
        })
        .catch(function(err){
          toast(err.message || 'No se pudo guardar');
        });
    }, 260);
  }

  function updateLiveResBox(){
    var p = findById(state.currentId);
    var box = $('cv2-inv-res-box');
    if(!p || !box) return;

    var phys = 0;
    if(p.is_variable && p.variations && p.variations.length){
      sec.querySelectorAll('[data-vinput]').forEach(function(inp){
        phys += Math.max(0, Number(inp.value || 0));
      });
    } else {
      phys = Math.max(0, Number($('cv2-inv-d-stock').value || 0));
    }
    var red = Number(p.reserved_reduced || 0);
    var pend = Number(p.reserved_pending || 0);
    var tot = Number(p.reserved_total || 0);
    var webAvail = Math.max(0, phys - red);

    if(tot > 0){
      var ids = formatOrderIds(p.reserved_orders);
      var extraPend = pend > 0 ? (' (incl. ' + pend + ' pend. pago)') : '';
      box.className = 'cv2-inv-res-box';
      box.innerHTML = 'En tienda: <strong>' + phys + '</strong> · Reservados: <strong>' + tot + '</strong>' +
        (ids ? ' (' + esc(ids) + ')' : '') + extraPend +
        ' · Disponible en web: <strong>' + webAvail + '</strong>';
      box.hidden = false;
    } else {
      box.className = 'cv2-inv-res-box is-clean';
      box.innerHTML = 'En tienda: <strong>' + phys + '</strong> · Sin pedidos reservados · Disponible en web: <strong>' + phys + '</strong>';
      box.hidden = false;
    }
  }

  function formatDimsPreview(d){
    var parts = [];
    if(d.length || d.width || d.height){
      parts.push((d.length || '?') + ' × ' + (d.width || '?') + ' × ' + (d.height || '?') + ' cm');
    }
    if(d.weight) parts.push(d.weight + ' kg');
    if(d.size) parts.push(sizeLabel(d.size));
    return parts.join(' · ');
  }

  function applyDimsToInputs(d){
    if(d.length) $('cv2-inv-d-length').value = d.length;
    if(d.width)  $('cv2-inv-d-width').value  = d.width;
    if(d.height) $('cv2-inv-d-height').value = d.height;
    if(d.weight) $('cv2-inv-d-weight').value = d.weight;
    if(d.size){
      state.shipSize = d.size;
      sec.querySelectorAll('[data-ship-size]').forEach(function(b){
        b.classList.toggle('is-on', b.dataset.shipSize === state.shipSize);
      });
    }
  }

  function openDetail(pid, fromScan){
    var p = findById(pid);
    if(!p) return;
    state.currentId = pid;
    state.scannedSource = !!fromScan;
    state.shipSize = p.shipping_size || 'estandar';
    state.scrollY = window.scrollY || 0;

    $('cv2-inv-d-img').src = p.image || '';
    var photoStatus = $('cv2-inv-d-photo-status');
    if(photoStatus) photoStatus.textContent = '';
    var photoInp0 = $('cv2-inv-d-photo');
    if(photoInp0) photoInp0.value = '';
    $('cv2-inv-d-sku').textContent = (p.sku || p.inventory_code || ('ID ' + p.id)) + ' · Tienda propia';
    $('cv2-inv-d-name').textContent = p.name;
    var subParts = [];
    if(fromScan) subParts.push('QR escaneado');
    if(!p.has_price) subParts.push('Borrador · Pendiente de precio');
    subParts.push(p.has_dimensions ? (p.length + '×' + p.width + '×' + p.height + ' cm') : 'Sin medidas aún');
    $('cv2-inv-d-sub').textContent = subParts.join(' · ');

    var simpleBox = $('cv2-inv-simple-stock');
    var varBox    = $('cv2-inv-var-list');
    if(p.is_variable && p.variations && p.variations.length){
      simpleBox.hidden = true;
      varBox.hidden = false;
      var vhtml = [];
      for(var i = 0; i < p.variations.length; i++){
        var v = p.variations[i];
        var vPhys = (v.physical_stock !== null && v.physical_stock !== undefined) ? Number(v.physical_stock) : Number(v.stock || 0);
        var vResHtml = '';
        if(v.reserved_total && v.reserved_total > 0){
          var vids = formatOrderIds(v.reserved_orders);
          vResHtml = '<span class="cv2-inv-var-res">' + v.reserved_total + ' reserv. (' + esc(vids) + ') · Web: ' + Number(v.web_stock || 0) + '</span>';
        }
        vhtml.push(
          '<div class="cv2-inv-var-row" data-vid="' + v.id + '">' +
            '<div class="cv2-inv-var-label">' + esc(v.label) + (v.sku ? '<span class="cv2-inv-var-sku">' + esc(v.sku) + '</span>' : '') + vResHtml + '</div>' +
            '<div class="cv2-inv-stepper">' +
              '<button type="button" class="cv2-inv-step-btn" data-vstep="-1" data-vid="' + v.id + '">−</button>' +
              '<input type="number" class="cv2-inv-var-input" data-vinput="' + v.id + '" value="' + vPhys + '" min="0" step="1" style="width:42px;border:0;text-align:center;font-size:15px;font-weight:500;background:transparent">' +
              '<button type="button" class="cv2-inv-step-btn" data-vstep="1" data-vid="' + v.id + '">+</button>' +
            '</div>' +
          '</div>'
        );
      }
      varBox.innerHTML = vhtml.join('');
    } else {
      simpleBox.hidden = false;
      varBox.hidden = true;
      var pPhys = (p.physical_stock !== null && p.physical_stock !== undefined) ? Number(p.physical_stock) : Number(p.stock || 0);
      $('cv2-inv-d-stock').value = pPhys;
    }

    updateLiveResBox();

    fillPriceCard(p);
    syncVisibleForPrice(p);

    // Medidas inteligentes: colapsado si listas, sugerencia externa o detectado en la web si faltan
    $('cv2-inv-d-length').value = p.length || '';
    $('cv2-inv-d-width').value  = p.width || '';
    $('cv2-inv-d-height').value = p.height || '';
    $('cv2-inv-d-weight').value = p.weight || '';
    $('cv2-inv-d-note').value   = p.note || '';

    sec.querySelectorAll('[data-ship-size]').forEach(function(b){
      b.classList.toggle('is-on', b.dataset.shipSize === state.shipSize);
    });

    var elStatusWrap = $('cv2-inv-dims-status-wrap');
    var elSummary    = $('cv2-inv-dims-summary');
    var elEditor     = $('cv2-inv-dims-editor');
    var elSuggestBox = $('cv2-inv-suggest-box');
    var elDetectBox  = $('cv2-inv-detect-box');

    elSuggestBox.hidden = true;
    elDetectBox.hidden  = true;

    if(p.has_dimensions){
      elStatusWrap.hidden = false;
      elSummary.textContent = formatDimsPreview({ length: p.length, width: p.width, height: p.height, weight: p.weight, size: p.shipping_size });
      elSummary.hidden = false;
      elEditor.hidden = true;
      $('cv2-inv-dims-edit-btn').textContent = 'Editar';
    } else {
      elStatusWrap.hidden = true;
      elSummary.hidden = true;
      elEditor.hidden = false;

      if(p.suggested_dims){
        $('cv2-inv-suggest-src').textContent = p.suggested_dims.source || '';
        $('cv2-inv-suggest-vals').textContent = formatDimsPreview(p.suggested_dims);
        elSuggestBox.hidden = false;
      }
      if(p.detected_dims){
        $('cv2-inv-detect-vals').textContent = formatDimsPreview(p.detected_dims) + (p.detected_dims.snippet ? ' (' + p.detected_dims.snippet + ')' : '');
        elDetectBox.hidden = false;
        // Prellenar campos vacíos con lo detectado en la descripción
        if(!$('cv2-inv-d-length').value && p.detected_dims.length) $('cv2-inv-d-length').value = p.detected_dims.length;
        if(!$('cv2-inv-d-width').value  && p.detected_dims.width)  $('cv2-inv-d-width').value  = p.detected_dims.width;
        if(!$('cv2-inv-d-height').value && p.detected_dims.height) $('cv2-inv-d-height').value = p.detected_dims.height;
        if(!$('cv2-inv-d-weight').value && p.detected_dims.weight) $('cv2-inv-d-weight').value = p.detected_dims.weight;
      }
    }

    elListScreen.hidden = true;
    elCreateScreen.hidden = true;
    elDetailScreen.hidden = false;
    window.scrollTo(0, 0);
  }

  function closeDetail(){
    elDetailScreen.hidden = true;
    elCreateScreen.hidden = true;
    elListScreen.hidden = false;
    state.currentId = null;
    window.scrollTo(0, state.scrollY || 0);
  }

  function nextPendingId(afterId){
    var items = getFiltered();
    var idx = -1;
    for(var i = 0; i < items.length; i++){
      if(items[i].id === afterId){ idx = i; break; }
    }
    for(var j = idx + 1; j < items.length; j++){
      if(!items[j].verified_today) return items[j].id;
    }
    for(var k = 0; k < idx; k++){
      if(!items[k].verified_today) return items[k].id;
    }
    if(idx >= 0 && idx + 1 < items.length) return items[idx + 1].id;
    return null;
  }

  function priceText(v){
    if(v === null || v === undefined || v === '') return '';
    var n = Number(v);
    if(!isFinite(n)) return String(v);
    return String(Math.round(n * 100) / 100);
  }

  function fillPriceCard(p){
    var card = $('cv2-inv-price-card');
    if(!card) return;
    card.hidden = !state.canManagePrices;
    if(!state.canManagePrices) return;
    var nameInp = $('cv2-inv-d-name-input');
    if(nameInp) nameInp.value = p.name || '';
    var priceInp = $('cv2-inv-d-price');
    var varBox = $('cv2-inv-var-prices');
    var hint = $('cv2-inv-price-hint');
    state.varPricesDiffer = false;
    varBox.hidden = true;
    varBox.innerHTML = '';
    var common = priceText(p.regular_price);
    if(p.is_variable && p.variations && p.variations.length){
      var vals = [];
      for(var i = 0; i < p.variations.length; i++){
        vals.push(priceText(p.variations[i].regular_price));
      }
      var uniq = vals.filter(function(x, idx){ return vals.indexOf(x) === idx; });
      if(uniq.length > 1){
        state.varPricesDiffer = true;
        common = '';
        var html = [];
        for(var j = 0; j < p.variations.length; j++){
          var v = p.variations[j];
          html.push('<label class="cv2-inv-field"><span>' + esc(v.label) + ' (USD)</span><input type="text" class="cv2-inv-note" data-vprice="' + v.id + '" inputmode="decimal" value="' + esc(priceText(v.regular_price)) + '"></label>');
        }
        varBox.innerHTML = html.join('');
        varBox.hidden = false;
        priceInp.parentNode.hidden = true;
      } else {
        common = uniq[0] || common;
        priceInp.parentNode.hidden = false;
      }
    } else {
      priceInp.parentNode.hidden = false;
    }
    priceInp.value = common;
    state.priceInitial = common;
    var sale = priceText(p.sale_price);
    hint.textContent = sale ? ('Tiene precio de oferta: ' + sale + ' USD.') : 'Puedes poner o cambiar el precio directamente.';
  }

  function typedPricePresent(){
    var priceInp = $('cv2-inv-d-price');
    if(priceInp && !priceInp.parentNode.hidden && priceInp.value.trim() !== '') return true;
    var any = false;
    sec.querySelectorAll('[data-vprice]').forEach(function(inp){ if(inp.value.trim() !== '') any = true; });
    return any;
  }

  function syncVisibleForPrice(p){
    var visInput = $('cv2-inv-d-visible');
    var willHave = !!p.has_price || (state.canManagePrices && typedPricePresent());
    if(!willHave){
      visInput.checked = false;
      visInput.disabled = true;
      $('cv2-inv-visible-title').textContent = 'Pendiente de precio (borrador)';
      $('cv2-inv-visible-hint').textContent = state.canManagePrices ? 'Pon el precio para poder publicar' : 'Falta el precio para publicar';
    } else {
      visInput.disabled = false;
      if(!p.has_price && state.canManagePrices){
        visInput.checked = true;
      } else {
        visInput.checked = !!p.is_published;
      }
      $('cv2-inv-visible-title').textContent = 'Visible y disponible';
      $('cv2-inv-visible-hint').textContent = "Web · CORE · Pa'llá";
    }
  }

  function saveAndNext(){
    var p = findById(state.currentId);
    if(!p) return;
    var btn = $('cv2-inv-save-next');
    btn.disabled = true;
    btn.textContent = 'Guardando…';

    var payload = {
      product_id: p.id,
      visible: (p.has_price || (state.canManagePrices && typedPricePresent())) ? $('cv2-inv-d-visible').checked : false,
      shipping_size: state.shipSize,
      length: $('cv2-inv-d-length').value.trim(),
      width: $('cv2-inv-d-width').value.trim(),
      height: $('cv2-inv-d-height').value.trim(),
      weight: $('cv2-inv-d-weight').value.trim(),
      note: $('cv2-inv-d-note').value.trim()
    };

    if(p.is_variable && p.variations && p.variations.length){
      payload.variations = [];
      sec.querySelectorAll('[data-vinput]').forEach(function(inp){
        payload.variations.push({ id: Number(inp.dataset.vinput), physical_stock: Math.max(0, Number(inp.value || 0)) });
      });
    } else {
      payload.physical_stock = Math.max(0, Number($('cv2-inv-d-stock').value || 0));
    }

    if(state.canManagePrices && $('cv2-inv-price-card')){
      var nameInp = $('cv2-inv-d-name-input');
      if(nameInp && nameInp.value.trim() !== '') payload.name = nameInp.value.trim();
      var priceInp = $('cv2-inv-d-price');
      if(state.varPricesDiffer){
        payload.variation_prices = [];
        sec.querySelectorAll('[data-vprice]').forEach(function(inp){
          payload.variation_prices.push({ id: Number(inp.dataset.vprice), price: inp.value.trim() });
        });
      } else if(priceInp && priceInp.value.trim() !== '' && priceInp.value.trim() !== state.priceInitial){
        payload.price = priceInp.value.trim();
      } else if(priceInp && !p.has_price && priceInp.value.trim() !== ''){
        payload.price = priceInp.value.trim();
      }
    }

    var nextId = nextPendingId(p.id);
    api('save', { method: 'POST', body: payload })
      .then(function(res){
        if(res && res.product){
          replaceProduct(res.product);
          recalcStats();
          renderList();
        }
        toast('Guardado ✓');
        if(nextId && nextId !== p.id){
          openDetail(nextId, false);
        } else {
          closeDetail();
        }
      })
      .catch(function(err){
        toast(err.message || 'Error al guardar');
      })
      .finally(function(){
        btn.disabled = false;
        btn.textContent = 'Guardar y siguiente';
      });
  }

  // ===== CREAR PRODUCTO NUEVO =====
  function populateCategories(){
    var sel = $('cv2-inv-c-cat');
    if(!sel) return;
    var html = ['<option value="">Sin categoría</option>'];
    for(var i = 0; i < state.categories.length; i++){
      var c = state.categories[i];
      html.push('<option value="' + c.id + '">' + esc(c.name) + '</option>');
    }
    sel.innerHTML = html.join('');
  }

  function addCreateVarRow(optVal, stockVal){
    var box = $('cv2-inv-c-var-rows');
    var row = document.createElement('div');
    row.className = 'cv2-inv-c-var-row';
    row.innerHTML =
      '<input type="text" class="cv2-inv-note" data-cv-opt placeholder="Opción (ej. Negro)" value="' + esc(optVal || '') + '">' +
      '<input type="number" class="cv2-inv-note" data-cv-stock min="0" step="1" inputmode="numeric" placeholder="Stock" value="' + (stockVal != null ? Number(stockVal) : 1) + '">' +
      '<button type="button" class="cv2-inv-c-var-del" aria-label="Quitar">×</button>';
    box.appendChild(row);
  }

  function openCreateScreen(){
    state.scrollY = window.scrollY || 0;
    state.createType = 'simple';
    state.createShipSize = 'estandar';
    state.createPhotoFile = null;

    $('cv2-inv-create-form').reset();
    $('cv2-inv-c-stock').value = '1';
    $('cv2-inv-c-attr').value = 'Color';
    $('cv2-inv-c-preview').innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>';

    $('cv2-inv-c-simple-box').hidden = false;
    $('cv2-inv-c-var-box').hidden = true;
    $('cv2-inv-c-var-rows').innerHTML = '';
    addCreateVarRow('', 1);
    addCreateVarRow('', 1);

    sec.querySelectorAll('[data-create-type]').forEach(function(b){
      b.classList.toggle('is-on', b.dataset.createType === 'simple');
    });
    sec.querySelectorAll('[data-c-ship-size]').forEach(function(b){
      b.classList.toggle('is-on', b.dataset.cShipSize === 'estandar');
    });

    populateCategories();
    elListScreen.hidden = true;
    elDetailScreen.hidden = true;
    elCreateScreen.hidden = false;
    window.scrollTo(0, 0);
  }

  function handleCreatePhotoChange(input){
    var f = input.files && input.files[0];
    if(!f) return;
    state.createPhotoFile = f;
    var url = URL.createObjectURL(f);
    $('cv2-inv-c-preview').innerHTML = '<img src="' + url + '" alt="Vista previa">';
  }

  function submitCreateProduct(e){
    e.preventDefault();
    var name = $('cv2-inv-c-name').value.trim();
    if(!name){
      toast('Escribe el nombre del producto');
      $('cv2-inv-c-name').focus();
      return;
    }

    var fd = new FormData();
    fd.append('name', name);
    fd.append('type', state.createType);
    fd.append('category_id', $('cv2-inv-c-cat').value || '0');
    fd.append('sku', $('cv2-inv-c-sku').value.trim());
    fd.append('shipping_size', state.createShipSize);
    fd.append('length', $('cv2-inv-c-length').value.trim());
    fd.append('width', $('cv2-inv-c-width').value.trim());
    fd.append('height', $('cv2-inv-c-height').value.trim());
    fd.append('weight', $('cv2-inv-c-weight').value.trim());
    fd.append('note', $('cv2-inv-c-note').value.trim());
    if(state.canManagePrices && $('cv2-inv-c-price')){
      fd.append('price', $('cv2-inv-c-price').value.trim());
    }

    if(state.createPhotoFile){
      fd.append('photo', state.createPhotoFile);
    }

    if(state.createType === 'variable'){
      var vars = [];
      $('cv2-inv-c-var-rows').querySelectorAll('.cv2-inv-c-var-row').forEach(function(r){
        var opt = r.querySelector('[data-cv-opt]').value.trim();
        var st  = Math.max(0, Number(r.querySelector('[data-cv-stock]').value || 0));
        if(opt) vars.push({ option: opt, stock: st });
      });
      if(!vars.length){
        toast('Añade al menos una opción');
        return;
      }
      fd.append('attribute_name', $('cv2-inv-c-attr').value.trim() || 'Color');
      fd.append('variations', JSON.stringify(vars));
    } else {
      fd.append('stock', String(Math.max(0, Number($('cv2-inv-c-stock').value || 0))));
    }

    var btn = $('cv2-inv-create-submit');
    btn.disabled = true;
    btn.textContent = 'Creando…';

    api('create', { method: 'POST', body: fd })
      .then(function(res){
        if(res && res.product){
          replaceProduct(res.product);
          recalcStats();
          renderList();
          toast(res.product.has_price ? 'Producto creado ✓' : 'Producto creado en borrador ✓');
          openDetail(res.product.id, false);
        }
      })
      .catch(function(err){
        toast(err.message || 'No se pudo crear el producto');
      })
      .finally(function(){
        btn.disabled = false;
        btn.textContent = 'Crear producto';
      });
  }

  // ===== AÑADIR VARIACIÓN A PRODUCTO EXISTENTE =====
  function openAddVarModal(){
    var p = findById(state.currentId);
    if(!p) return;
    $('cv2-inv-addvar-form').reset();
    $('cv2-inv-av-stock').value = '1';
    $('cv2-inv-av-option').value = '';

    if(p.is_variable){
      $('cv2-inv-av-simple-fields').hidden = true;
      var hint = $('cv2-inv-av-var-hint');
      hint.textContent = 'Se añadirá como nueva opción de ' + (p.primary_attr_label || 'variante') + '.';
      hint.hidden = false;
    } else {
      $('cv2-inv-av-simple-fields').hidden = false;
      $('cv2-inv-av-var-hint').hidden = true;
      $('cv2-inv-av-attr').value = 'Color';
      $('cv2-inv-av-cur-opt').value = 'Estándar';
      var curStock = (p.physical_stock !== null && p.physical_stock !== undefined) ? p.physical_stock : Number(p.stock || 0);
      $('cv2-inv-av-cur-hint').textContent = '(actual: ' + curStock + ' uds)';
    }
    $('cv2-inv-addvar-modal').hidden = false;
    $('cv2-inv-av-option').focus();
  }

  function submitAddVariation(e){
    e.preventDefault();
    var p = findById(state.currentId);
    if(!p) return;
    var opt = $('cv2-inv-av-option').value.trim();
    if(!opt){
      toast('Escribe el nombre de la nueva opción');
      return;
    }

    var fd = new FormData();
    fd.append('product_id', String(p.id));
    fd.append('option', opt);
    fd.append('stock', String(Math.max(0, Number($('cv2-inv-av-stock').value || 0))));
    if(!p.is_variable){
      fd.append('attribute_name', $('cv2-inv-av-attr').value.trim() || 'Color');
      fd.append('current_option', $('cv2-inv-av-cur-opt').value.trim() || 'Estándar');
    }
    var photoInp = $('cv2-inv-av-photo');
    if(photoInp && photoInp.files && photoInp.files[0]){
      fd.append('photo', photoInp.files[0]);
    }

    var btn = $('cv2-inv-addvar-submit');
    btn.disabled = true;
    btn.textContent = 'Guardando…';

    api('add-variation', { method: 'POST', body: fd })
      .then(function(res){
        if(res && res.product){
          replaceProduct(res.product);
          recalcStats();
          renderList();
          $('cv2-inv-addvar-modal').hidden = true;
          openDetail(res.product.id, false);
          toast('Variación añadida ✓');
        }
      })
      .catch(function(err){
        toast(err.message || 'No se pudo añadir la variación');
      })
      .finally(function(){
        btn.disabled = false;
        btn.textContent = 'Guardar variación';
      });
  }

  // ===== QR SCANNER =====
  function stopCamera(){
    if(state.scanTimer){ clearInterval(state.scanTimer); state.scanTimer = null; }
    if(state.stream){
      state.stream.getTracks().forEach(function(t){ t.stop(); });
      state.stream = null;
    }
  }

  function handleCodeLookup(code){
    code = String(code || '').trim();
    if(!code) return;
    stopCamera();
    $('cv2-inv-scan-modal').hidden = true;
    var q = norm(code);
    for(var i = 0; i < state.products.length; i++){
      var p = state.products[i];
      if(norm(p.sku) === q || norm(p.inventory_code) === q || String(p.id) === code || norm('cv-' + p.id) === q){
        openDetail(p.id, true);
        return;
      }
    }
    api('lookup?code=' + encodeURIComponent(code))
      .then(function(res){
        if(res && res.product){
          replaceProduct(res.product);
          recalcStats();
          renderList();
          openDetail(res.product.id, true);
        }
      })
      .catch(function(err){
        toast(err.message || 'Código no encontrado');
      });
  }

  function openScanner(){
    var modal = $('cv2-inv-scan-modal');
    var msg   = $('cv2-inv-scan-msg');
    var video = $('cv2-inv-video');
    var camBox = $('cv2-inv-cam-box');
    $('cv2-inv-manual-code').value = '';
    modal.hidden = false;

    if(!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia){
      camBox.hidden = true;
      msg.textContent = 'Tu navegador no permite abrir la cámara aquí. Escribe el SKU o ID abajo.';
      return;
    }
    camBox.hidden = false;
    msg.textContent = 'Iniciando cámara del móvil…';
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
      .then(function(stream){
        state.stream = stream;
        video.srcObject = stream;
        video.play();
        if('BarcodeDetector' in window){
          msg.textContent = 'Apunta la cámara de tu móvil al código QR del producto.';
          var detector = new window.BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13'] });
          state.scanTimer = setInterval(function(){
            if(video.readyState < 2) return;
            detector.detect(video).then(function(codes){
              if(codes && codes.length && codes[0].rawValue){
                handleCodeLookup(codes[0].rawValue);
              }
            }).catch(function(){});
          }, 350);
        } else {
          msg.textContent = 'Cámara activa (sin lector QR automático en este navegador). Escribe el SKU abajo.';
        }
      })
      .catch(function(){
        camBox.hidden = true;
        msg.textContent = 'No se pudo abrir la cámara. Escribe el SKU o ID abajo.';
      });
  }

  // ===== GENERADOR QR SVG PURO (sin CDN, 100% offline en Cuba) =====
  var QR = (function(){
    var EXP = new Array(256), LOG = new Array(256);
    for(var i=0;i<8;i++) EXP[i]=1<<i;
    for(var i=8;i<256;i++) EXP[i]=EXP[i-4]^EXP[i-5]^EXP[i-6]^EXP[i-8];
    for(var i=0;i<255;i++) LOG[EXP[i]]=i;
    function gexp(n){ while(n<0) n+=255; while(n>=256) n-=255; return EXP[n]; }
    function glog(n){ return LOG[n]; }
    function polyMul(a,b){
      var res = new Array(a.length+b.length-1).fill(0);
      for(var i=0;i<a.length;i++) for(var j=0;j<b.length;j++) res[i+j]^=gexp(glog(a[i])+glog(b[j]));
      return res;
    }
    function polyMod(a,b){
      if(a.length<b.length) return a;
      var ratio = glog(a[0])-glog(b[0]);
      var res = a.slice();
      for(var i=0;i<b.length;i++) res[i]^=gexp(glog(b[i])+ratio);
      while(res.length && res[0]===0) res.shift();
      return polyMod(res,b);
    }
    function rsPoly(ecLen){
      var p=[1];
      for(var i=0;i<ecLen;i++) p=polyMul(p,[1,gexp(i)]);
      return p;
    }
    var VERS = [null,[19,7,[]],[34,10,[6,18]],[55,15,[6,22]],[80,20,[6,26]]];
    function bch(d, poly, bits){
      var v = d << bits;
      while(v.toString(2).length >= poly.toString(2).length){
        v ^= poly << (v.toString(2).length - poly.toString(2).length);
      }
      return (d << bits) | v;
    }
    function make(text){
      var bytes = [];
      for(var i=0;i<text.length;i++){
        var c = text.charCodeAt(i);
        bytes.push(c < 128 ? c : 63);
      }
      var ver = 1;
      while(ver <= 4 && bytes.length + 2 > VERS[ver][0]) ver++;
      if(ver > 4){ bytes = bytes.slice(0, 76); ver = 4; }
      var dc = VERS[ver][0], ec = VERS[ver][1], size = ver*4 + 17;
      var bits = [];
      function pushBits(val, len){ for(var i=len-1;i>=0;i--) bits.push((val>>>i)&1); }
      pushBits(4, 4);
      pushBits(bytes.length, 8);
      for(var i=0;i<bytes.length;i++) pushBits(bytes[i], 8);
      for(var i=0;i<4 && bits.length < dc*8;i++) bits.push(0);
      while(bits.length % 8) bits.push(0);
      var data = [];
      for(var i=0;i<bits.length;i+=8){
        var b=0; for(var j=0;j<8;j++) b=(b<<1)|bits[i+j]; data.push(b);
      }
      var pad = [0xEC, 0x11], pi=0;
      while(data.length < dc) data.push(pad[pi++ & 1]);
      var ecc = polyMod(data.concat(new Array(ec).fill(0)), rsPoly(ec));
      while(ecc.length < ec) ecc.unshift(0);
      var code = data.concat(ecc);

      var m = []; for(var r=0;r<size;r++) m.push(new Array(size).fill(null));
      function setF(r,c,v){ if(r>=0&&c>=0&&r<size&&c<size) m[r][c]=v; }
      function finder(r,c){
        for(var dr=-1;dr<=7;dr++) for(var dc2=-1;dc2<=7;dc2++){
          var inB = dr>=0&&dr<=6&&dc2>=0&&dc2<=6;
          var dark = inB && (dr===0||dr===6||dc2===0||dc2===6||(dr>=2&&dr<=4&&dc2>=2&&dc2<=4));
          setF(r+dr, c+dc2, dark);
        }
      }
      finder(0,0); finder(0,size-7); finder(size-7,0);
      var ap = VERS[ver][2];
      for(var a=0;a<ap.length;a++) for(var b=0;b<ap.length;b++){
        var ar=ap[a], ac=ap[b];
        if(m[ar][ac]!==null) continue;
        for(var dr=-2;dr<=2;dr++) for(var dc2=-2;dc2<=2;dc2++)
          setF(ar+dr, ac+dc2, Math.max(Math.abs(dr),Math.abs(dc2))!==1);
      }
      for(var i=8;i<size-8;i++){
        if(m[6][i]===null) m[6][i]=(i%2===0);
        if(m[i][6]===null) m[i][6]=(i%2===0);
      }
      var fmt = bch(0x08, 0x537, 10) ^ 0x5412;
      for(var i=0;i<15;i++){
        var bit = ((fmt >>> i) & 1) === 1;
        if(i<6) m[i][8]=bit; else if(i<8) m[i+1][8]=bit; else m[size-15+i][8]=bit;
        if(i<8) m[8][size-1-i]=bit; else if(i<9) m[8][15-i]=bit; else m[8][14-i]=bit;
      }
      m[size-8][8]=true;

      var inc=-1, row=size-1, bitIdx=7, byteIdx=0;
      for(var col=size-1;col>0;col-=2){
        if(col===6) col--;
        while(true){
          for(var c=0;c<2;c++){
            if(m[row][col-c]===null){
              var dark = false;
              if(byteIdx < code.length) dark = ((code[byteIdx] >>> bitIdx) & 1) === 1;
              if(((row + col - c) % 2) === 0) dark = !dark;
              m[row][col-c] = dark;
              bitIdx--;
              if(bitIdx < 0){ byteIdx++; bitIdx = 7; }
            }
          }
          row += inc;
          if(row < 0 || row >= size){ row -= inc; inc = -inc; break; }
        }
      }
      var rects = [];
      for(var r=0;r<size;r++) for(var c=0;c<size;c++) if(m[r][c]) rects.push('<rect x="'+(c+2)+'" y="'+(r+2)+'" width="1" height="1"/>');
      var vb = size + 4;
      return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '+vb+' '+vb+'" shape-rendering="crispEdges"><rect width="'+vb+'" height="'+vb+'" fill="#FFFFFF"/><g fill="#18181B">'+rects.join('')+'</g></svg>';
    }
    return { svg: make };
  })();

  function openQrModal(){
    var p = findById(state.currentId);
    if(!p) return;
    var payload = p.sku || p.inventory_code || ('CV-' + p.id);
    $('cv2-inv-qr-svg').innerHTML = QR.svg(payload);
    $('cv2-inv-qr-sku').textContent = payload;
    $('cv2-inv-qr-name').textContent = p.name;
    $('cv2-inv-qr-modal').hidden = false;
  }

  // ===== EVENTOS =====
  if(elSearch){
    elSearch.addEventListener('input', function(){
      state.query = elSearch.value;
      renderList();
    });
  }

  sec.addEventListener('click', function(e){
    var chip = e.target.closest('[data-inv-filter]');
    if(chip){
      state.filter = chip.dataset.invFilter;
      sec.querySelectorAll('[data-inv-filter]').forEach(function(b){
        b.classList.toggle('is-on', b.dataset.invFilter === state.filter);
      });
      renderList();
      return;
    }

    var step = e.target.closest('[data-step]');
    if(step){
      e.stopPropagation();
      quickAdjust(Number(step.dataset.pid), Number(step.dataset.step));
      return;
    }

    var vstep = e.target.closest('[data-vstep]');
    if(vstep){
      var inp = sec.querySelector('[data-vinput="' + vstep.dataset.vid + '"]');
      if(inp){
        inp.value = Math.max(0, Number(inp.value || 0) + Number(vstep.dataset.vstep));
        updateLiveResBox();
      }
      return;
    }

    var opener = e.target.closest('[data-open-id]');
    if(opener){
      openDetail(Number(opener.dataset.openId), false);
      return;
    }

    var seg = e.target.closest('[data-ship-size]');
    if(seg){
      state.shipSize = seg.dataset.shipSize;
      sec.querySelectorAll('[data-ship-size]').forEach(function(b){
        b.classList.toggle('is-on', b.dataset.shipSize === state.shipSize);
      });
      return;
    }

    var ctype = e.target.closest('[data-create-type]');
    if(ctype){
      state.createType = ctype.dataset.createType;
      sec.querySelectorAll('[data-create-type]').forEach(function(b){
        b.classList.toggle('is-on', b.dataset.createType === state.createType);
      });
      $('cv2-inv-c-simple-box').hidden = (state.createType !== 'simple');
      $('cv2-inv-c-var-box').hidden = (state.createType !== 'variable');
      return;
    }

    var cship = e.target.closest('[data-c-ship-size]');
    if(cship){
      state.createShipSize = cship.dataset.cShipSize;
      sec.querySelectorAll('[data-c-ship-size]').forEach(function(b){
        b.classList.toggle('is-on', b.dataset.cShipSize === state.createShipSize);
      });
      return;
    }

    var delOpt = e.target.closest('.cv2-inv-c-var-del');
    if(delOpt){
      var rows = $('cv2-inv-c-var-rows').querySelectorAll('.cv2-inv-c-var-row');
      if(rows.length > 1) delOpt.closest('.cv2-inv-c-var-row').remove();
      return;
    }
  });

  sec.addEventListener('input', function(e){
    if(e.target && (e.target.id === 'cv2-inv-d-stock' || e.target.hasAttribute('data-vinput'))){
      updateLiveResBox();
    }
  });

  $('cv2-inv-new-btn').addEventListener('click', openCreateScreen);
  $('cv2-inv-create-back').addEventListener('click', closeDetail);
  $('cv2-inv-c-cam').addEventListener('change', function(){ handleCreatePhotoChange(this); });
  $('cv2-inv-c-gal').addEventListener('change', function(){ handleCreatePhotoChange(this); });
  $('cv2-inv-c-minus').addEventListener('click', function(){
    var i = $('cv2-inv-c-stock'); i.value = Math.max(0, Number(i.value || 0) - 1);
  });
  $('cv2-inv-c-plus').addEventListener('click', function(){
    var i = $('cv2-inv-c-stock'); i.value = Math.max(0, Number(i.value || 0) + 1);
  });
  $('cv2-inv-c-add-opt').addEventListener('click', function(){ addCreateVarRow('', 1); });
  $('cv2-inv-create-form').addEventListener('submit', submitCreateProduct);

  $('cv2-inv-back').addEventListener('click', closeDetail);
  $('cv2-inv-d-minus').addEventListener('click', function(){
    var i = $('cv2-inv-d-stock'); i.value = Math.max(0, Number(i.value || 0) - 1);
    updateLiveResBox();
  });
  $('cv2-inv-d-plus').addEventListener('click', function(){
    var i = $('cv2-inv-d-stock'); i.value = Math.max(0, Number(i.value || 0) + 1);
    updateLiveResBox();
  });
  $('cv2-inv-dims-edit-btn').addEventListener('click', function(){
    var ed = $('cv2-inv-dims-editor');
    ed.hidden = !ed.hidden;
    this.textContent = ed.hidden ? 'Editar' : 'Ocultar';
  });
  $('cv2-inv-apply-suggest').addEventListener('click', function(){
    var p = findById(state.currentId);
    if(p && p.suggested_dims){
      applyDimsToInputs(p.suggested_dims);
      $('cv2-inv-suggest-box').hidden = true;
      toast('Sugerencia aplicada ✓');
    }
  });
  $('cv2-inv-apply-detect').addEventListener('click', function(){
    var p = findById(state.currentId);
    if(p && p.detected_dims){
      applyDimsToInputs(p.detected_dims);
      $('cv2-inv-detect-box').hidden = true;
      toast('Medidas de la web aplicadas ✓');
    }
  });

  $('cv2-inv-add-var-btn').addEventListener('click', openAddVarModal);
  $('cv2-inv-addvar-close').addEventListener('click', function(){ $('cv2-inv-addvar-modal').hidden = true; });
  $('cv2-inv-addvar-form').addEventListener('submit', submitAddVariation);

  $('cv2-inv-save-next').addEventListener('click', saveAndNext);
  sec.addEventListener('input', function(e){
    if(!state.canManagePrices || !state.currentId) return;
    var t = e.target;
    if(!t || !(t.id === 'cv2-inv-d-price' || (t.dataset && t.dataset.vprice))) return;
    var p = findById(state.currentId);
    if(p && !p.has_price) syncVisibleForPrice(p);
  });
  $('cv2-inv-scan-btn').addEventListener('click', openScanner);
  $('cv2-inv-scan-close').addEventListener('click', function(){ stopCamera(); $('cv2-inv-scan-modal').hidden = true; });
  $('cv2-inv-manual-form').addEventListener('submit', function(e){
    e.preventDefault();
    handleCodeLookup($('cv2-inv-manual-code').value);
  });
  $('cv2-inv-print-btn').addEventListener('click', openQrModal);
  $('cv2-inv-qr-close').addEventListener('click', function(){ $('cv2-inv-qr-modal').hidden = true; });
  $('cv2-inv-qr-do-print').addEventListener('click', function(){ window.print(); });

  function loadProducts(){
    if(state.loading || state.loaded) return;
    state.loading = true;
    elList.innerHTML = '<div class="cv2-inv-loading">Cargando productos de la tienda…</div>';
    api('products')
      .then(function(res){
        state.products = (res && Array.isArray(res.products)) ? res.products : [];
        state.canManagePrices = !!(res && res.can_manage_prices);
        state.categories = (res && Array.isArray(res.categories)) ? res.categories : [];
        state.loaded = true;
        recalcStats();
        renderList();
      })
      .catch(function(err){
        elList.innerHTML = '<div class="cv2-inv-empty">' + esc(err.message || 'No se pudo cargar el inventario.') + '</div>';
      })
      .finally(function(){ state.loading = false; });
  }

  document.addEventListener('cv2:viewchange', function(e){
    if(e && e.detail && e.detail.view === 'inventario'){
      loadProducts();
    } else {
      stopCamera();
    }
  });

  if(sec.classList.contains('is-active')){
    loadProducts();
  }

  // 27-dic (Zayri): «Cambiar foto» en la ficha. Sube al momento y muestra la vista previa.
  var photoInput = $('cv2-inv-d-photo');
  if(photoInput){
    photoInput.addEventListener('change', function(){
      var file = photoInput.files && photoInput.files[0];
      var pid = state.currentId;
      var status = $('cv2-inv-d-photo-status');
      if(!file || !pid) return;
      if(file.size > 8 * 1024 * 1024){ if(status) status.textContent = 'La foto supera 8 MB.'; photoInput.value=''; return; }
      var img = $('cv2-inv-d-img');
      var prevSrc = img ? img.src : '';
      var localUrl = '';
      try { localUrl = URL.createObjectURL(file); if(img) img.src = localUrl; } catch(e){}
      if(status) status.textContent = 'Subiendo foto…';
      var fd = new FormData();
      fd.append('product_id', String(pid));
      fd.append('photo', file);
      api('photo', { method: 'POST', body: fd }).then(function(d){
        var url = (d && d.image) ? d.image : localUrl;
        if(img && url) img.src = url;
        var p = findById(pid);
        if(p && d && d.image) p.image = d.image;
        var row = sec.querySelector('[data-inv-id="' + pid + '"] img');
        if(row && d && d.image) row.src = d.image;
        if(status) status.textContent = 'Foto actualizada';
      }).catch(function(err){
        if(img) img.src = prevSrc;
        if(status) status.textContent = (err && err.message) ? err.message : 'No se pudo cambiar la foto.';
      }).then(function(){ photoInput.value = ''; });
    });
  }
})();
