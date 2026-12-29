/* Área de Gestoras v2 · Casa Viva */
(function(){
  'use strict';

  var cfg = window.cvgaV2 || {};
  function $(s, ctx){ return (ctx || document).querySelector(s); }
  function $$(s, ctx){ return Array.prototype.slice.call((ctx || document).querySelectorAll(s)); }

  var toastTimer;
  function toast(msg){
    var el = $('#cv2-toast');
    if(!el){
      el = document.createElement('div');
      el.id = 'cv2-toast';
      el.className = 'cv2-toast';
      el.setAttribute('role', 'status');
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.add('is-show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function(){ el.classList.remove('is-show'); }, 2400);
  }

  function copyText(text, label){
    if(navigator.clipboard && navigator.clipboard.writeText){
      navigator.clipboard.writeText(text).then(function(){
        toast(label || 'Copiado');
      }).catch(function(){
        fallbackCopy(text, label);
      });
    } else {
      fallbackCopy(text, label);
    }
  }
  function fallbackCopy(text, label){
    try{
      var ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
      toast(label || 'Copiado');
    }catch(e){ toast('No se pudo copiar'); }
  }

  function fmtUsd(n){
    var v = Number(n || 0);
    return '$' + v.toFixed(2).replace('.', ',') + ' USD';
  }
  function fmtCup(n){
    var v = Math.round(Number(n || 0));
    return v.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' CUP';
  }
  function escapeHtml(s){
    return String(s || '').replace(/[&<>"']/g, function(m){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
    });
  }

  // Login password eye toggle
  document.addEventListener('click', function(e){
    var eye = e.target.closest('[data-cv2-eye]');
    if(!eye) return;
    var wrap = eye.closest('.cv2-input-wrap');
    var inp = wrap ? wrap.querySelector('input') : null;
    if(!inp) return;
    inp.type = inp.type === 'password' ? 'text' : 'password';
    eye.setAttribute('aria-pressed', inp.type === 'text' ? 'true' : 'false');
  });

  var app = $('#cv2-app');
  if(!app) return;

  // =========================================================================
  // 1. View Routing & Deep Links
  // =========================================================================
  var MAIN_TABS = ['inicio','pedidos','novedades','cobrar','mas'];

  function tabForView(view){
    if(MAIN_TABS.indexOf(view) !== -1) return view;
    if(view === 'promo') return 'novedades';
    return 'mas';
  }

  var VIEW_ALIASES = {
    dashboard: 'inicio',
    ventas: 'pedidos',
    comisiones: 'pedidos',
    mensajeria: 'pedidos',
    pagos: 'cobrar',
    materiales: 'fotos',
    catalogo: 'novedades',
    'mis-clientes': 'clientes',
    busca: 'buscar',
    'nexo-busca': 'buscar',
    'avisos-config': 'app-movil',
    app: 'app-movil',
    push: 'app-movil',
    herramientas: 'mas',
    contabilidad: 'contabilidad',
    proveedor: 'proveedor',
    'ventas-proveedor': 'proveedor',
    preguntas: 'preguntas',
    articulos: 'articulos',
    vendedor: 'vendedor'
  };

  function showView(view, opts){
    opts = opts || {};
    var target = String(view || 'inicio').replace(/^#/, '');
    if(VIEW_ALIASES[target]) target = VIEW_ALIASES[target];
    var highlightOrderId = null;

    if(target.indexOf('pedidos-') === 0){
      highlightOrderId = target.slice('pedidos-'.length);
      target = 'pedidos';
    } else if(target.indexOf('promo-') === 0){
      openPromo(target.slice('promo-'.length), false);
      return;
    }

    var panel = $('.cv2-view[data-view="' + target + '"]', app);
    if(!panel) target = 'inicio';

    $$('.cv2-view', app).forEach(function(v){
      v.classList.toggle('is-active', v.dataset.view === target);
    });
    var tab = tabForView(target);
    $$('.cv2-nav a', app).forEach(function(a){
      a.classList.toggle('is-on', a.dataset.go === tab);
    });

    if(!opts.skipHash){
      var nextHash = '#' + (highlightOrderId ? 'pedidos-' + highlightOrderId : target);
      if(location.hash !== nextHash) history.replaceState(null, '', nextHash);
    }
    window.scrollTo(0, 0);

    if(target === 'avisos'){ loadNotifications(); }
    if(target === 'app-movil'){ syncPushDenied(); syncInstallUi(); }
    if(target === 'tienda' || target === 'invitar'){ renderAllQrs(); }
    if(target === 'pedidos'){ pollOrdersLive(); }
    try { document.dispatchEvent(new CustomEvent('cv2:viewchange', { detail: { view: target } })); } catch(_e){}
    if(highlightOrderId){
      var card = $('.cv2-order-card[data-order-id="' + highlightOrderId + '"]', app);
      if(card){
        setTimeout(function(){
          card.scrollIntoView({ behavior: 'smooth', block: 'center' });
          card.style.boxShadow = '0 0 0 2px #0D3B45';
          setTimeout(function(){ card.style.boxShadow = ''; }, 2400);
        }, 120);
      }
    }
  }

  document.addEventListener('click', function(e){
    var go = e.target.closest('[data-go]');
    if(go){
      e.preventDefault();
      var dest = go.dataset.go;
      if(go.dataset.payMethod){
        var radio = $('input[name="cvd_pay_method"][value="' + go.dataset.payMethod + '"]');
        if(radio){ radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
      }
      showView(dest);
      return;
    }

    var copyBtn = e.target.closest('[data-copy]');
    if(copyBtn){
      e.preventDefault();
      var val = copyBtn.dataset.copy || '';
      if(val.charAt(0) === '#'){
        var el = $(val);
        copyText(el ? (el.value || el.textContent || '') : '', copyBtn.dataset.copyLabel || 'Copiado');
      } else {
        copyText(val, copyBtn.dataset.copyLabel || 'Copiado');
      }
    }
  });

  window.addEventListener('hashchange', function(){
    var h = (location.hash || '#inicio').replace(/^#/, '');
    if(h) showView(h, { skipHash: true });
  });

  // =========================================================================
  // 2. Pedidos Filter & Modal Vale del Cliente (+ Canvas PNG Export)
  // =========================================================================
  var orderCards = $$('.cv2-order-card', app);
  $$('[data-order-filter]', app).forEach(function(btn){
    btn.addEventListener('click', function(){
      var f = btn.dataset.orderFilter;
      $$('[data-order-filter]', app).forEach(function(b){ b.classList.toggle('is-on', b === btn); });
      var visible = 0;
      orderCards.forEach(function(c){
        var ok = (f === 'all') || (f === 'pickup' ? c.dataset.pickup === '1' : c.dataset.orderGroup === f);
        c.hidden = !ok;
        if(ok) visible++;
      });
      var pBanner = $('#cv2-pickup-banner');
      if(pBanner) pBanner.hidden = (f !== 'pickup');
      var emp = $('#cv2-orders-empty');
      if(emp) emp.hidden = visible > 0;
    });
  });

  var currentVale = null;
  var valeModal = $('#cv2-vale-modal');

  function openValeModal(data){
    currentVale = data;
    if(!valeModal) return;
    $('#cv2-vale-num').textContent = 'Vale #' + data.number;
    $('#cv2-vale-date').textContent = data.date || '';
    $('#cv2-vale-client').textContent = data.client || 'Cliente';
    $('#cv2-vale-addr').textContent = data.address || (data.pickup ? 'Recogida en tienda Casa Viva' : 'Entrega a domicilio');
    var list = $('#cv2-vale-items');
    list.innerHTML = '';
    (data.items || []).forEach(function(it){
      var row = document.createElement('div');
      row.className = 'cv2-vale-item';
      row.innerHTML = '<span>' + escapeHtml(it.name) + ' × ' + it.qty + '</span><strong>' + fmtUsd(it.client_total) + '</strong>';
      list.appendChild(row);
    });
    $('#cv2-vale-total-usd').textContent = fmtUsd(data.client_total);
    $('#cv2-vale-total-cup').textContent = data.rate > 0 ? '≈ ' + fmtCup(data.client_total * data.rate) : '';

    var lines = [
      '🧾 *Vale Casa Viva #' + data.number + '*',
      data.date ? ('Fecha: ' + data.date) : '',
      'Cliente: ' + (data.client || 'Cliente'),
      data.pickup ? 'Entrega: Recogida en tienda' : (data.address ? ('Dirección: ' + data.address) : ''),
      ''
    ];
    (data.items || []).forEach(function(it){
      lines.push('• ' + it.name + ' ×' + it.qty + ': ' + fmtUsd(it.client_total));
    });
    lines.push('');
    lines.push('*Total a pagar: ' + fmtUsd(data.client_total) + '*' + (data.rate > 0 ? ' (≈ ' + fmtCup(data.client_total * data.rate) + ')' : ''));
    lines.push('Estado: Confirmado ✅');
    var valePhone = String(data.client_phone || '').replace(/\D+/g, '');
    $('#cv2-vale-wa').href = 'https://wa.me/' + valePhone + '?text=' + encodeURIComponent(lines.filter(Boolean).join('\n'));
    $('#cv2-vale-wa').textContent = valePhone ? 'Enviar al cliente' : 'Enviar WhatsApp';
    valeModal.hidden = false;
  }

  document.addEventListener('click', function(e){
    var vb = e.target.closest('[data-open-vale]');
    if(vb){
      e.preventDefault();
      try{ openValeModal(JSON.parse(vb.dataset.openVale)); }
      catch(err){ toast('No se pudo abrir el vale'); }
      return;
    }
    if(e.target.closest('[data-close-modal]') || (e.target.classList && e.target.classList.contains('cv2-modal-bg'))){
      $$('.cv2-modal-bg').forEach(function(m){ m.hidden = true; });
    }
  });

  function roundRect(ctx, x, y, w, h, r){
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  var saveValeBtn = $('#cv2-vale-save');
  if(saveValeBtn){
    saveValeBtn.addEventListener('click', function(){
      if(!currentVale) return;
      var d = currentVale;
      var items = d.items || [];
      var W = 780;
      var H = 560 + Math.max(1, items.length) * 58;
      var canvas = document.createElement('canvas');
      canvas.width = W; canvas.height = H;
      var ctx = canvas.getContext('2d');

      ctx.fillStyle = '#FFFFFF';
      ctx.fillRect(0, 0, W, H);
      ctx.fillStyle = '#0D3B45';
      ctx.fillRect(0, 0, W, 148);

      ctx.fillStyle = '#F6F1E6';
      ctx.font = '500 32px Inter, -apple-system, sans-serif';
      ctx.fillText('CV · CASA VIVA', 44, 72);
      ctx.font = '400 22px Inter, -apple-system, sans-serif';
      ctx.fillStyle = 'rgba(246,241,230,0.82)';
      ctx.fillText('Vale de pedido #' + d.number + (d.date ? '  ·  ' + d.date : ''), 44, 114);

      ctx.fillStyle = '#F0FDF4';
      roundRect(ctx, 44, 178, 178, 42, 21); ctx.fill();
      ctx.fillStyle = '#15803D';
      ctx.font = '500 21px Inter, -apple-system, sans-serif';
      ctx.fillText('✓ Confirmado', 66, 206);

      var y = 264;
      ctx.fillStyle = '#71717A'; ctx.font = '500 20px Inter, -apple-system, sans-serif';
      ctx.fillText('Cliente', 44, y);
      ctx.fillStyle = '#18181B'; ctx.font = '500 24px Inter, -apple-system, sans-serif';
      ctx.fillText((d.client || 'Cliente').slice(0, 42), 44, y + 32);

      y += 74;
      ctx.fillStyle = '#71717A'; ctx.font = '500 20px Inter, -apple-system, sans-serif';
      ctx.fillText(d.pickup ? 'Modalidad' : 'Entrega', 44, y);
      ctx.fillStyle = '#18181B'; ctx.font = '400 22px Inter, -apple-system, sans-serif';
      var addr = d.address || (d.pickup ? 'Recogida en tienda Casa Viva' : 'Entrega a domicilio');
      ctx.fillText(addr.slice(0, 52), 44, y + 30);

      y += 58;
      ctx.strokeStyle = 'rgba(0,0,0,0.08)'; ctx.lineWidth = 2;
      ctx.beginPath(); ctx.moveTo(44, y); ctx.lineTo(W - 44, y); ctx.stroke();

      y += 40;
      items.forEach(function(it){
        ctx.fillStyle = '#18181B'; ctx.font = '400 23px Inter, -apple-system, sans-serif';
        ctx.fillText((it.name || 'Producto').slice(0, 36) + ' ×' + it.qty, 44, y);
        ctx.font = '500 23px Inter, -apple-system, sans-serif';
        var pr = fmtUsd(it.client_total);
        ctx.fillText(pr, W - 44 - ctx.measureText(pr).width, y);
        y += 54;
      });

      y += 10;
      ctx.fillStyle = '#F7F7F8';
      roundRect(ctx, 44, y, W - 88, 96, 20); ctx.fill();
      ctx.fillStyle = '#18181B'; ctx.font = '500 24px Inter, -apple-system, sans-serif';
      ctx.fillText('Total a pagar', 68, y + 46);
      ctx.font = '600 32px Inter, -apple-system, sans-serif';
      var tot = fmtUsd(d.client_total);
      ctx.fillText(tot, W - 68 - ctx.measureText(tot).width, y + 48);
      if(d.rate > 0){
        ctx.fillStyle = '#71717A'; ctx.font = '400 20px Inter, -apple-system, sans-serif';
        var cupTxt = '≈ ' + fmtCup(d.client_total * d.rate);
        ctx.fillText(cupTxt, W - 68 - ctx.measureText(cupTxt).width, y + 80);
      }

      var link = document.createElement('a');
      link.download = 'vale-casa-viva-' + d.number + '.png';
      link.href = canvas.toDataURL('image/png');
      link.click();
      toast('Vale guardado como imagen');
    });
  }

  // =========================================================================
  // 3. Listo para promocionar (#promo-<id>)
  // =========================================================================
  var newsCatalog = cfg.news || [];
  var currentPromo = null;
  var promoChannel = 'estados';
  var promoImgIndex = 0;

  function buildPromoCopy(p, channel){
    var usd = fmtUsd(p.price);
    var cup = cfg.rate > 0 ? ' (≈ ' + fmtCup(p.price * cfg.rate) + ')' : '';
    var avail = p.avail || 'Disponible en Casa Viva';
    if(channel === 'revolico'){
      return p.name + '\nPrecio: ' + usd + cup + '\n' + avail + ' · Entrega a domicilio o recogida en tienda.\n\nVer fotos y pedir directo aquí:\n' + p.url;
    }
    if(channel === 'facebook'){
      return '✨ ' + p.name + '\n💵 ' + usd + cup + '\n📦 ' + avail + '\n\n¿Lo quieres? Escríbeme o pídelo directo en mi tienda:\n👉 ' + p.url;
    }
    if(channel === 'instagram'){
      return '✨ ' + p.name + '\n💵 ' + usd + cup + '\n📦 ' + avail + '\n\nPídelo por DM o en el enlace:\n' + p.url + '\n#CasaViva #LaHabana #HogarCuba';
    }
    return '✨ ' + p.name + '\n💵 ' + usd + cup + '\n' + avail + '\nPídelo aquí 👇\n' + p.url;
  }

  function renderPromoView(){
    if(!currentPromo) return;
    var p = currentPromo;
    $('#cv2-promo-title').textContent = p.name;
    $('#cv2-promo-price-usd').textContent = fmtUsd(p.price);
    $('#cv2-promo-price-cup').textContent = cfg.rate > 0 ? '≈ ' + fmtCup(p.price * cfg.rate) : '';
    var estGain = Math.max(0, (p.price - p.base) + (p.comm || 0));
    $('#cv2-promo-gain').textContent = estGain > 0 ? 'Ganas ' + fmtUsd(estGain) : '';

    var track = $('#cv2-promo-track');
    track.innerHTML = '';
    var imgs = (p.images && p.images.length) ? p.images : (p.image ? [p.image] : []);
    promoImgIndex = 0;
    imgs.forEach(function(src, i){
      var slide = document.createElement('div');
      slide.className = 'cv2-gallery-slide';
      slide.innerHTML = '<img src="' + escapeHtml(src) + '" alt="' + escapeHtml(p.name) + ' (' + (i + 1) + ')" loading="eager">';
      track.appendChild(slide);
    });
    $('#cv2-promo-count').textContent = imgs.length > 0 ? ('1 / ' + imgs.length) : '0 / 0';
    var dlAllBtn = $('#cv2-promo-dl-all');
    if(dlAllBtn){
      dlAllBtn.textContent = imgs.length > 1 ? ('Descargar ' + imgs.length + ' fotos') : 'Descargar foto';
      dlAllBtn.hidden = imgs.length <= 1;
    }
    var dlOneBtn = $('#cv2-promo-dl-one');
    if(dlOneBtn){
      dlOneBtn.classList.toggle('cv2-btn-full', imgs.length <= 1);
      dlOneBtn.style.flex = imgs.length <= 1 ? '1 1 100%' : '';
    }
    var vidBtn = $('#cv2-promo-video-btn');
    if(vidBtn){
      if(p.video_url){
        vidBtn.href = p.video_url;
        vidBtn.hidden = false;
      } else {
        vidBtn.href = '#';
        vidBtn.hidden = true;
      }
    }

    var peInput = $('#cv2-promo-price-input');
    if(peInput){ peInput.value = Number(p.price).toFixed(2); peInput.min = Number(p.base).toFixed(2); }
    $('#cv2-promo-price-edit').hidden = true;
    updatePromoCopy();
  }

  var SHARE_LABELS = {
    estados: 'Compartir en WhatsApp (foto + texto)',
    revolico: 'Publicar en Revolico',
    facebook: 'Compartir en Facebook (foto + texto)',
    instagram: 'Compartir en Instagram (foto + texto)'
  };

  function updatePromoCopy(){
    if(!currentPromo) return;
    var txt = buildPromoCopy(currentPromo, promoChannel);
    $('#cv2-promo-copy-text').textContent = txt;
    var shareBtn = $('#cv2-promo-share-btn');
    if(shareBtn) shareBtn.textContent = SHARE_LABELS[promoChannel] || SHARE_LABELS.estados;
  }

  var fotosDataCache = null;
  function getFotosData(){
    if(fotosDataCache) return fotosDataCache;
    var el = document.querySelector('[data-cvgf-data]');
    if(!el){ fotosDataCache = { items: [], cats: [] }; return fotosDataCache; }
    try { fotosDataCache = JSON.parse(el.textContent || '{}') || { items: [], cats: [] }; }
    catch(_e){ fotosDataCache = { items: [], cats: [] }; }
    return fotosDataCache;
  }

  function parseUsdLabel(str){
    var s = String(str || '').replace(/[^\d.,]/g, '');
    if(!s) return 0;
    var dot = s.lastIndexOf('.'), comma = s.lastIndexOf(',');
    if(dot > -1 && comma > -1) s = dot > comma ? s.replace(/,/g, '') : s.replace(/\./g, '').replace(',', '.');
    else if(comma > -1) s = s.replace(/,(?=.*,)/g, '').replace(',', '.');
    var n = parseFloat(s);
    return isFinite(n) && n > 0 ? n : 0;
  }

  function promoFromFotosItem(it){
    var urlMatch = String(it.t || '').match(/https?:\/\/\S+/);
    var imgs = (it.i || []).map(function(row){ return row[1] || row[0]; }).filter(Boolean);
    var price = parseUsdLabel(it.p);
    return {
      id: it.id,
      name: it.n || '',
      price: price,
      base: price,
      comm: 0,
      avail: it.m ? 'Encargo 24 h' : 'En tienda · Listo hoy',
      url: urlMatch ? urlMatch[0] : (location.origin + '/tienda/'),
      image: imgs[0] || '',
      images: imgs,
      video_url: ''
    };
  }

  function openPromo(pid, pushHash){
    var found = null;
    for(var i = 0; i < newsCatalog.length; i++){
      if(String(newsCatalog[i].id) === String(pid)){ found = newsCatalog[i]; break; }
    }
    if(!found){
      var fd = getFotosData();
      for(var j = 0; j < (fd.items || []).length; j++){
        if(String(fd.items[j].id) === String(pid)){
          found = promoFromFotosItem(fd.items[j]);
          break;
        }
      }
    }
    if(!found){ showView('novedades'); return; }
    currentPromo = found;
    promoChannel = 'estados';
    $$('[data-promo-channel]', app).forEach(function(b){ b.classList.toggle('is-on', b.dataset.promoChannel === 'estados'); });
    renderPromoView();
    showView('promo', { skipHash: true });
    if(pushHash !== false) history.replaceState(null, '', '#promo-' + found.id);
  }

  document.addEventListener('click', function(e){
    var openBtn = e.target.closest('[data-open-promo]');
    if(openBtn){ e.preventDefault(); openPromo(openBtn.dataset.openPromo, true); }
  });

  var promoTrack = $('#cv2-promo-track');
  if(promoTrack){
    promoTrack.addEventListener('scroll', function(){
      var w = promoTrack.clientWidth || 1;
      var total = promoTrack.children.length;
      promoImgIndex = Math.max(0, Math.min(Math.round(promoTrack.scrollLeft / w), total - 1));
      $('#cv2-promo-count').textContent = total > 0 ? ((promoImgIndex + 1) + ' / ' + total) : '0 / 0';
    }, { passive: true });
  }

  $$('[data-promo-channel]', app).forEach(function(btn){
    btn.addEventListener('click', function(){
      promoChannel = btn.dataset.promoChannel;
      $$('[data-promo-channel]', app).forEach(function(b){ b.classList.toggle('is-on', b === btn); });
      updatePromoCopy();
    });
  });

  function downloadImage(url, filename){
    return fetch(url, { mode: 'cors' }).then(function(r){ return r.blob(); }).then(function(blob){
      var objUrl = URL.createObjectURL(blob);
      var a = document.createElement('a');
      a.href = objUrl; a.download = filename; a.click();
      setTimeout(function(){ URL.revokeObjectURL(objUrl); }, 2500);
    }).catch(function(){ window.open(url, '_blank', 'noopener'); });
  }

  var dlOne = $('#cv2-promo-dl-one');
  if(dlOne){
    dlOne.addEventListener('click', function(){
      if(!currentPromo) return;
      var imgs = (currentPromo.images && currentPromo.images.length) ? currentPromo.images : [currentPromo.image];
      var url = imgs[promoImgIndex] || imgs[0];
      if(!url) return;
      toast('Descargando foto...');
      downloadImage(url, 'casaviva-' + currentPromo.id + '-' + (promoImgIndex + 1) + '.jpg');
    });
  }
  var dlAll = $('#cv2-promo-dl-all');
  if(dlAll){
    dlAll.addEventListener('click', function(){
      if(!currentPromo) return;
      var imgs = (currentPromo.images && currentPromo.images.length) ? currentPromo.images : [currentPromo.image];
      toast('Descargando ' + imgs.length + ' foto(s)...');
      imgs.forEach(function(u, idx){
        setTimeout(function(){ downloadImage(u, 'casaviva-' + currentPromo.id + '-' + (idx + 1) + '.jpg'); }, idx * 350);
      });
    });
  }

  var copyPromoBtn = $('#cv2-promo-copy-btn');
  if(copyPromoBtn){
    copyPromoBtn.addEventListener('click', function(){
      if(!currentPromo) return;
      copyText(buildPromoCopy(currentPromo, promoChannel), 'Texto y enlace copiados');
    });
  }

  function currentPromoImageUrl(){
    if(!currentPromo) return '';
    var imgs = (currentPromo.images && currentPromo.images.length) ? currentPromo.images : (currentPromo.image ? [currentPromo.image] : []);
    return imgs[promoImgIndex] || imgs[0] || '';
  }

  function fetchPhotoAsFile(url, filename){
    return fetch(url, { credentials: 'same-origin' })
      .then(function(r){ if(!r.ok) throw new Error('img'); return r.blob(); })
      .then(function(blob){
        var type = blob.type && blob.type.indexOf('image/') === 0 ? blob.type : 'image/jpeg';
        return new File([blob], filename, { type: type });
      });
  }

  function openChannelFallback(channel, txt, productUrl, imgUrl, filename){
    if(imgUrl) downloadImage(imgUrl, filename);
    if(channel === 'revolico'){
      window.open('https://www.revolico.com/item/publish', '_blank', 'noopener');
    } else if(channel === 'facebook'){
      window.open('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(productUrl || location.href) + '&quote=' + encodeURIComponent(txt), '_blank', 'noopener');
    } else if(channel === 'instagram'){
      window.open('https://www.instagram.com/', '_blank', 'noopener');
    } else {
      window.open('https://wa.me/?text=' + encodeURIComponent(txt), '_blank', 'noopener');
    }
  }

  var sharePromoBtn = $('#cv2-promo-share-btn');
  if(sharePromoBtn){
    sharePromoBtn.addEventListener('click', function(){
      if(!currentPromo) return;
      var p = currentPromo;
      var ch = promoChannel;
      var txt = buildPromoCopy(p, ch);
      var imgUrl = currentPromoImageUrl();
      var filename = 'casaviva-' + p.id + '-' + (promoImgIndex + 1) + '.jpg';

      // Always copy text to clipboard as backup
      if(navigator.clipboard && navigator.clipboard.writeText){
        navigator.clipboard.writeText(txt).catch(function(){});
      }

      if(ch === 'revolico'){
        toast('Anuncio copiado y foto lista · Abriendo Revolico');
        openChannelFallback('revolico', txt, p.url, imgUrl, filename);
        return;
      }

      var targetHint = ch === 'facebook' ? 'Facebook' : (ch === 'instagram' ? 'Instagram' : 'WhatsApp o Estados');
      if(imgUrl && navigator.share && navigator.canShare){
        sharePromoBtn.disabled = true;
        fetchPhotoAsFile(imgUrl, filename).then(function(file){
          if(navigator.canShare({ files: [file] })){
            toast('Texto copiado, elige ' + targetHint);
            return navigator.share({ files: [file], text: txt, title: p.name });
          }
          toast('Texto copiado · Descargando foto...');
          openChannelFallback(ch, txt, p.url, imgUrl, filename);
        }).catch(function(err){
          if(err && err.name === 'AbortError') return;
          toast('Texto copiado · Descargando foto...');
          openChannelFallback(ch, txt, p.url, imgUrl, filename);
        }).finally(function(){
          sharePromoBtn.disabled = false;
        });
        return;
      }

      toast('Texto copiado · Descargando foto...');
      openChannelFallback(ch, txt, p.url, imgUrl, filename);
    });
  }

  var togglePriceBtn = $('#cv2-promo-toggle-price');
  if(togglePriceBtn){
    togglePriceBtn.addEventListener('click', function(){
      var box = $('#cv2-promo-price-edit');
      if(box) box.hidden = !box.hidden;
    });
  }
  var savePromoPriceBtn = $('#cv2-promo-save-price');
  if(savePromoPriceBtn){
    savePromoPriceBtn.addEventListener('click', function(){
      if(!currentPromo) return;
      var inp = $('#cv2-promo-price-input');
      var val = inp ? inp.value.trim() : '';
      saveSinglePrice(currentPromo.id, val).then(function(ok){
        if(ok){
          currentPromo.price = Math.max(currentPromo.base, parseFloat(val) || currentPromo.base);
          renderPromoView();
        }
      });
    });
  }

  // =========================================================================
  // 4. Mis precios (#precios)
  // =========================================================================
  function saveSinglePrice(productId, priceStr){
    var fd = new FormData();
    fd.append('action', 'cvd_save_gestora_price');
    fd.append('nonce', cfg.priceNonce || '');
    fd.append('product_id', String(productId));
    fd.append('price', priceStr);
    return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(j){
        if(j && j.success){ toast((j.data && j.data.message) || 'Precio guardado'); return true; }
        toast((j && j.data && j.data.message) || 'No se pudo guardar'); return false;
      }).catch(function(){ toast('Error de conexión'); return false; });
  }

  // 3.16.1: el buscador de Mis precios consulta todo el catálogo en el servidor.
  var priceSearch = $('#cv2-price-search');
  var priceList = $('#cv2-price-list');
  var priceStatus = $('#cv2-price-status');
  var priceEmpty = $('#cv2-price-empty');
  var priceMore = $('#cv2-price-more');
  var priceInitialHtml = priceList ? priceList.innerHTML : '';
  var priceInitialStatus = priceStatus ? priceStatus.textContent : '';
  var priceState = { q: '', page: 1, pages: 1, loading: false, seq: 0 };
  var priceTimer = null;

  function priceCardHtml(p){
    var base = Number(p.base || 0);
    var price = Number(p.price || base);
    var extra = Math.max(0, price - base);
    var minStr = base.toFixed(2);
    return '<article class="cv2-price-card" data-product-id="' + escapeHtml(String(p.id)) + '" data-base="' + escapeHtml(String(base)) + '" data-search="' + escapeHtml(String(p.name || '').toLowerCase()) + '">'
      + '<div class="cv2-price-top">'
      + '<img class="cv2-thumb" src="' + escapeHtml(p.image || '') + '" alt="" loading="lazy">'
      + '<div class="cv2-price-meta"><div class="cv2-order-title">' + escapeHtml(p.name || '') + '</div>'
      + '<div class="cv2-price-nums"><span>Base: <b>' + escapeHtml(fmtUsd(base)) + '</b></span>'
      + '<span>Tu precio: <b data-price-current>' + escapeHtml(fmtUsd(price)) + '</b></span>'
      + '<span class="is-gain" data-price-extra>' + (extra > 0.009 ? '+' + escapeHtml(fmtUsd(extra)) + ' extra' : 'Precio base') + '</span></div></div>'
      + '<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-price-edit-toggle>Editar</button></div>'
      + '<div class="cv2-price-edit" hidden>'
      + '<input class="cv2-input cv2-price-input" type="number" step="0.01" min="' + minStr + '" value="' + (extra > 0.009 ? price.toFixed(2) : '') + '" placeholder="Mín. ' + minStr + ' USD">'
      + '<button type="button" class="cv2-btn cv2-btn-sm" data-price-save>Guardar</button></div>'
      + '</article>';
  }

  function fetchPrices(append){
    if(!priceList || !cfg.pricesUrl) return;
    var seq = ++priceState.seq;
    priceState.loading = true;
    if(priceStatus) priceStatus.textContent = priceState.q ? 'Buscando «' + priceState.q + '» en todo el catálogo…' : 'Cargando…';
    var url = cfg.pricesUrl + (cfg.pricesUrl.indexOf('?') === -1 ? '?' : '&') + 'page=' + priceState.page + '&per_page=24' + (priceState.q ? '&q=' + encodeURIComponent(priceState.q) : '');
    fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.restNonce || '' } })
      .then(function(r){ if(!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function(data){
        if(seq !== priceState.seq) return;
        priceState.loading = false;
        var items = (data && data.items) ? data.items : [];
        priceState.pages = (data && data.pages) ? data.pages : 1;
        var html = items.map(priceCardHtml).join('');
        if(append){ priceList.insertAdjacentHTML('beforeend', html); }
        else { priceList.innerHTML = html; }
        var total = (data && data.total) || 0;
        if(priceEmpty) priceEmpty.hidden = append ? true : items.length > 0;
        if(priceStatus){
          priceStatus.textContent = priceState.q
            ? (total + (total === 1 ? ' resultado' : ' resultados') + ' para «' + priceState.q + '» en todo el catálogo')
            : priceInitialStatus;
        }
        if(priceMore) priceMore.hidden = priceState.page >= priceState.pages;
      })
      .catch(function(){
        if(seq !== priceState.seq) return;
        priceState.loading = false;
        if(priceStatus) priceStatus.textContent = 'No se pudo buscar. Revisa tu conexión e inténtalo otra vez.';
      });
  }

  if(priceSearch && priceList){
    priceSearch.setAttribute('placeholder', 'Buscar en todo el catálogo...');
    priceSearch.addEventListener('input', function(){
      clearTimeout(priceTimer);
      priceTimer = setTimeout(function(){
        var q = priceSearch.value.trim();
        priceState.q = q;
        priceState.page = 1;
        if(priceEmpty) priceEmpty.hidden = true;
        if(!q){
          priceState.seq++;
          priceList.innerHTML = priceInitialHtml;
          if(priceStatus) priceStatus.textContent = priceInitialStatus;
          if(priceMore) priceMore.hidden = true;
          return;
        }
        fetchPrices(false);
      }, 280);
    });
  }
  if(priceMore){
    priceMore.addEventListener('click', function(){
      if(priceState.page < priceState.pages && !priceState.loading){
        priceState.page++;
        fetchPrices(true);
      }
    });
  }

  document.addEventListener('click', function(e){
    var editBtn = e.target.closest('[data-price-edit-toggle]');
    if(editBtn){
      var card = editBtn.closest('.cv2-price-card');
      var box = card ? card.querySelector('.cv2-price-edit') : null;
      if(box) box.hidden = !box.hidden;
      return;
    }

    var saveBtn = e.target.closest('[data-price-save]');
    if(saveBtn){
      var c = saveBtn.closest('.cv2-price-card');
      var pid = c.dataset.productId;
      var base = parseFloat(c.dataset.base || '0');
      var inp = c.querySelector('.cv2-price-input');
      var val = inp ? inp.value.trim() : '';
      saveBtn.disabled = true;
      saveSinglePrice(pid, val).then(function(ok){
        saveBtn.disabled = false;
        if(ok){
          var num = val === '' ? base : Math.max(base, parseFloat(val) || base);
          var extra = Math.max(0, num - base);
          var lbl = c.querySelector('[data-price-current]');
          var glbl = c.querySelector('[data-price-extra]');
          if(lbl) lbl.textContent = fmtUsd(num);
          if(glbl) glbl.textContent = extra > 0 ? ('+' + fmtUsd(extra) + ' extra') : 'Precio base';
          var eb = c.querySelector('.cv2-price-edit');
          if(eb) eb.hidden = true;
        }
      });
      return;
    }

    var bulkBtn = e.target.closest('[data-bulk-margin]');
    if(bulkBtn){
      var delta = parseFloat(bulkBtn.dataset.bulkMargin || '0');
      $$('[data-bulk-margin]', app).forEach(function(b){ b.classList.toggle('is-on', b === bulkBtn); });
      var fd = new FormData();
      fd.append('action', 'cvd_save_gestora_bulk_margin');
      fd.append('nonce', cfg.priceNonce || '');
      fd.append('delta', String(delta));
      toast('Aplicando margen...');
      fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(j){
          if(j && j.success){
            toast((j.data && j.data.message) || 'Precios actualizados');
            $$('.cv2-price-card', app).forEach(function(card){
              var b = parseFloat(card.dataset.base || '0');
              var next = delta <= 0 ? b : +(b + delta).toFixed(2);
              var lbl = card.querySelector('[data-price-current]');
              var glbl = card.querySelector('[data-price-extra]');
              var inp = card.querySelector('.cv2-price-input');
              if(lbl) lbl.textContent = fmtUsd(next);
              if(glbl) glbl.textContent = delta > 0 ? ('+' + fmtUsd(delta) + ' extra') : 'Precio base';
              if(inp) inp.value = delta > 0 ? next.toFixed(2) : '';
            });
          } else {
            toast((j && j.data && j.data.message) || 'No se pudo aplicar');
          }
        }).catch(function(){ toast('Error de conexión'); });
    }
  });

  // =========================================================================
  // 5. PWA Install (1-tap Chrome beforeinstallprompt) + Real Web Push + Test Push
  // =========================================================================
  var deferredInstall = window.__cvdInstallPrompt || null;
  var isStandalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;

  function syncInstallUi(){
    if(isStandalone){
      $$('[data-cv2-install-pwa]').forEach(function(el){ el.hidden = true; });
      $$('[data-cv2-installed-badge]').forEach(function(el){ el.hidden = false; });
    }
  }
  syncInstallUi();

  window.addEventListener('cvd:installready', function(){
    if(window.__cvdInstallPrompt) deferredInstall = window.__cvdInstallPrompt;
  });
  window.addEventListener('beforeinstallprompt', function(e){
    e.preventDefault();
    deferredInstall = e;
    window.__cvdInstallPrompt = e;
  });
  window.addEventListener('appinstalled', function(){
    deferredInstall = null;
    window.__cvdInstallPrompt = null;
    isStandalone = true;
    syncInstallUi();
    toast('¡App Casa Viva instalada!');
  });

  if('serviceWorker' in navigator){
    navigator.serviceWorker.register(cfg.swUrl || '/service-worker.js', { scope: '/' }).catch(function(){});
  }

  function urlBase64ToUint8Array(base64String){
    var padding = '='.repeat((4 - base64String.length % 4) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(base64);
    var out = new Uint8Array(raw.length);
    for(var i = 0; i < raw.length; ++i) out[i] = raw.charCodeAt(i);
    return out;
  }

  function updatePushBadge(isOn){
    $$('[data-push-status]').forEach(function(el){
      el.textContent = isOn ? 'Activados' : 'Sin activar';
      el.classList.toggle('cv2-pill-ok', !!isOn);
      el.classList.toggle('cv2-pill-warn', !isOn);
    });
    $$('[data-cv2-test-push][data-hide-when-off]').forEach(function(el){
      el.hidden = !isOn;
    });
  }
  if('Notification' in window && Notification.permission === 'granted' && (cfg.pushCount || 0) > 0){
    updatePushBadge(true);
  }

  // 3.16.1: si Chrome bloqueó los avisos, guía paso a paso en la misma pantalla.
  function syncPushDenied(force){
    var box = $('#cv2-push-denied');
    if(!box) return;
    var denied = !!force || ('Notification' in window && Notification.permission === 'denied');
    box.hidden = !denied;
    if(denied){
      $$('[data-push-status]').forEach(function(el){ el.textContent = 'Bloqueados'; el.classList.remove('cv2-pill-ok'); el.classList.add('cv2-pill-warn'); });
    }
  }
  if(navigator.permissions && navigator.permissions.query){
    try { navigator.permissions.query({ name: 'notifications' }).then(function(st){ st.onchange = function(){ syncPushDenied(); }; }).catch(function(){}); } catch(e){}
  }

  function enablePush(){
    if(!('serviceWorker' in navigator) || !('PushManager' in window)){
      toast('Tu navegador no admite avisos push (en iOS instala la app primero)');
      return;
    }
    if(!cfg.pushPublicKey){
      toast('Falta configurar la clave de avisos');
      return;
    }
    if('Notification' in window && Notification.permission === 'denied'){
      syncPushDenied(true);
      var deniedBox = $('#cv2-push-denied');
      if(deniedBox) deniedBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    Notification.requestPermission().then(function(perm){
      if(perm !== 'granted'){
        if(perm === 'denied'){ syncPushDenied(true); }
        else { toast('No se activaron los avisos. Toca «Activar avisos» y elige «Permitir».'); }
        return;
      }
      syncPushDenied(false);
      return navigator.serviceWorker.register(cfg.swUrl || '/service-worker.js', { scope: '/' })
        .then(function(){ return navigator.serviceWorker.ready; })
        .then(function(reg){
          return reg.pushManager.getSubscription().then(function(sub){
            if(sub) return sub;
            return reg.pushManager.subscribe({
              userVisibleOnly: true,
              applicationServerKey: urlBase64ToUint8Array(cfg.pushPublicKey)
            });
          });
        })
        .then(function(sub){
          var subJson = sub.toJSON ? sub.toJSON() : { endpoint: sub.endpoint };
          return fetch(cfg.pushSubscribeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
            body: JSON.stringify({
              endpoint: sub.endpoint,
              p256dh: (subJson.keys && subJson.keys.p256dh) || '',
              auth: (subJson.keys && subJson.keys.auth) || ''
            })
          });
        })
        .then(function(resp){
          if(resp && resp.ok){
            cfg.pushCount = Math.max(1, cfg.pushCount || 0);
            updatePushBadge(true);
            toast('¡Avisos activados en tu móvil!');
          } else {
            toast('No se pudo registrar el dispositivo');
          }
        });
    }).catch(function(){ toast('No se pudieron activar los avisos'); });
  }

  function testPush(){
    if(!cfg.pushTestUrl){ toast('Función de prueba no disponible'); return; }
    toast('Enviando aviso de prueba...');
    fetch(cfg.pushTestUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' }
    })
      .then(function(r){ return r.json(); })
      .then(function(j){
        if(j && j.sent > 0){ toast('¡Aviso de prueba enviado! Revisa tu pantalla'); }
        else if(j && j.subscriptions === 0){ toast('Toca primero «Activar avisos» en este móvil'); }
        else { toast('Aviso enviado (verifica permisos de Chrome)'); }
      })
      .catch(function(){ toast('No se pudo enviar el aviso de prueba'); });
  }

  function triggerInstall(){
    var promptEvt = deferredInstall || window.__cvdInstallPrompt;
    if(promptEvt){
      promptEvt.prompt();
      promptEvt.userChoice.then(function(choice){
        deferredInstall = null;
        window.__cvdInstallPrompt = null;
        if(choice && choice.outcome === 'accepted') toast('Instalando Casa Viva...');
      });
      return;
    }
    if(isStandalone){
      toast('La app ya está instalada');
      return;
    }
    var modal = $('#cv2-install-modal');
    if(modal) modal.hidden = false;
  }

  document.addEventListener('click', function(e){
    if(e.target.closest('[data-cv2-enable-push]')){ e.preventDefault(); enablePush(); }
    if(e.target.closest('[data-cv2-test-push]')){ e.preventDefault(); testPush(); }
    if(e.target.closest('[data-cv2-install-pwa]')){ e.preventDefault(); triggerInstall(); }
  });

  // =========================================================================
  // 6. Calculadora de cobro (completa v1 -> diseño v2)
  // =========================================================================
  (function initCalc(){
    var form = $('[data-cv2-calc]', app);
    if(!form) return;
    var rates = {};
    try { rates = JSON.parse(form.getAttribute('data-rates') || '{}') || {}; } catch(_e){}
    var usdEl = $('#cv2-calc-usd');
    var cupEl = $('#cv2-calc-cup');
    var shipEl = $('#cv2-calc-ship');
    var outEl = $('#cv2-calc-out');
    var copyBtn = $('#cv2-calc-copy');
    var lastText = '';

    function factor(v){ var n = Number(v); return isFinite(n) && n > 0 ? n : 0; }
    function usdVal(v){
      var s = String(v || '').replace(/[^\d.,]/g, '');
      var dot = s.lastIndexOf('.'), comma = s.lastIndexOf(',');
      if(dot > -1 && comma > -1) s = dot > comma ? s.replace(/,/g, '') : s.replace(/\./g, '').replace(',', '.');
      else if(comma > -1) s = s.replace(/,(?=.*,)/g, '').replace(',', '.');
      var n = parseFloat(s);
      return isFinite(n) && n > 0 ? n : 0;
    }
    function cupVal(v){ var n = parseInt(String(v || '').replace(/\D/g, ''), 10); return isFinite(n) && n > 0 ? n : 0; }
    function fmtCupInt(n){ return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' CUP'; }
    function fmtMoney(n, cur){
      var s = (Math.round(n * 100) / 100).toFixed(2).replace('.', ',').replace(/,00$/, '');
      return s.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' ' + cur;
    }

    function renderCalc(){
      var usd = usdVal(usdEl ? usdEl.value : '');
      var ship = cupVal(shipEl ? shipEl.value : '');
      if(!usd){
        if(outEl) outEl.innerHTML = '<li class="cv2-calc-empty">Escribe un precio en USD o CUP para ver todas las formas de pago.</li>';
        if(copyBtn) copyBtn.hidden = true;
        lastText = '';
        return;
      }
      var cupRate = factor(rates.cup) || factor(cfg.rate);
      var cupT = factor(rates.cupTransfer);
      var rows = [['Efectivo USD', fmtMoney(usd, 'USD'), '', false]];
      if(cupRate) rows.push(['CUP efectivo', fmtCupInt(usd * cupRate + ship), (cupT ? 'Efectivo' : 'Efectivo o transferencia') + (ship ? ' · incluye ' + fmtCupInt(ship) + ' de mensajería' : ''), true]);
      if(cupRate && cupT) rows.push(['CUP transferencia', fmtCupInt(usd * cupT + ship), 'Transferencia en CUP' + (ship ? ' · incluye ' + fmtCupInt(ship) + ' de mensajería' : ''), false]);
      if(factor(rates.eur)) rows.push(['Euro', fmtMoney(usd * factor(rates.eur), 'EUR'), 'Efectivo en euros', false]);
      if(factor(rates.clasica)) rows.push(['Tarjeta clásica', fmtMoney(usd * factor(rates.clasica), 'USD'), 'Transferencia a tarjeta clásica', false]);
      if(factor(rates.zelle)) rows.push(['Zelle', fmtMoney(usd * factor(rates.zelle), 'USD'), '', false]);
      if(rates.paypalPct !== null && rates.paypalPct !== undefined && isFinite(Number(rates.paypalPct))){
        rows.push(['PayPal', fmtMoney(usd * (1 + Number(rates.paypalPct) / 100), 'USD'), '', false]);
      }
      rows.push(['USDT', 'Consultar', 'Pregunta en el grupo General', false]);

      if(outEl){
        outEl.innerHTML = rows.map(function(r){
          return '<li' + (r[3] ? ' class="is-main"' : '') + '><span><b>' + escapeHtml(r[0]) + '</b>' + (r[2] ? '<small>' + escapeHtml(r[2]) + '</small>' : '') + '</span><strong>' + escapeHtml(r[1]) + '</strong></li>';
        }).join('') + (ship ? '<li class="cv2-calc-empty">Con las demás formas de pago, la mensajería (' + escapeHtml(fmtCupInt(ship)) + ') se paga aparte, en CUP, al mensajero.</li>' : '');
      }
      lastText = 'Precio: ' + fmtMoney(usd, 'USD') + (ship ? ' + mensajería ' + fmtCupInt(ship) : '') + '\n' +
        rows.filter(function(r){ return r[0] !== 'Efectivo USD' && r[1] !== 'Consultar'; })
            .map(function(r){ return '• ' + r[0] + ': ' + r[1] + (r[0].indexOf('CUP') === 0 && ship ? ' (con mensajería)' : ''); })
            .join('\n') +
        (ship ? '\nLa mensajería se paga en CUP al mensajero.' : '');
      if(copyBtn) copyBtn.hidden = false;
    }

    if(usdEl){
      usdEl.addEventListener('input', function(){
        var usd = usdVal(usdEl.value);
        var cupRate = factor(rates.cup) || factor(cfg.rate);
        if(cupEl) cupEl.value = (usd > 0 && cupRate > 0) ? String(Math.round(usd * cupRate)) : '';
        renderCalc();
      });
    }
    if(cupEl){
      cupEl.addEventListener('input', function(){
        var cup = cupVal(cupEl.value);
        var cupRate = factor(rates.cup) || factor(cfg.rate);
        if(usdEl) usdEl.value = (cup > 0 && cupRate > 0) ? (cup / cupRate).toFixed(2).replace(/\.00$/, '') : '';
        renderCalc();
      });
    }
    if(shipEl){
      shipEl.addEventListener('input', renderCalc);
    }
    form.addEventListener('submit', function(e){ e.preventDefault(); renderCalc(); });
    if(copyBtn){
      copyBtn.addEventListener('click', function(){
        if(lastText) copyText(lastText, 'Precios copiados para el cliente');
      });
    }
  })();

  // =========================================================================
  // 6b. QR en Mi tienda e Invitar gestoras
  // =========================================================================
  function cvdQrOptions(text, px, margin, level){
    level = level || 'M';
    var qr = window.CVQRCode.create(text, { errorCorrectionLevel: level });
    var scale = Math.max(1, Math.floor(px / (qr.modules.size + margin * 2)));
    return { scale: scale, margin: margin, errorCorrectionLevel: level, color: { dark: '#18181B', light: '#FFFFFF' } };
  }
  window.cvdQrOptions = window.cvdQrOptions || cvdQrOptions;

  function renderAllQrs(){
    if(!window.CVQRCode) return;
    var dpr = Math.min(window.devicePixelRatio || 1, 3);
    $$('canvas[data-qr]', app).forEach(function(canvas){
      if(canvas.dataset.qrDone === '1') return;
      var text = canvas.getAttribute('data-qr') || '';
      if(!text) return;
      var opts = cvdQrOptions(text, 180 * dpr, 4, 'M');
      window.CVQRCode.toCanvas(canvas, text, opts, function(err){
        if(!err){
          canvas.style.width = Math.round(canvas.width / dpr) + 'px';
          canvas.style.height = Math.round(canvas.height / dpr) + 'px';
          canvas.dataset.qrDone = '1';
        }
      });
    });
  }
  renderAllQrs();

  document.addEventListener('click', function(e){
    var saveBtn = e.target.closest('[data-cv2-save-qr]');
    if(!saveBtn) return;
    e.preventDefault();
    var card = saveBtn.closest('.cv2-qr-card');
    var canvas = card ? card.querySelector('canvas[data-qr]') : null;
    var text = canvas ? (canvas.getAttribute('data-qr') || '') : '';
    var fname = (canvas && canvas.getAttribute('data-qr-name')) || 'qr-casa-viva.png';
    function dl(url){
      var a = document.createElement('a');
      a.download = fname;
      a.href = url;
      document.body.appendChild(a);
      a.click();
      a.remove();
      toast('QR guardado');
    }
    if(text && window.CVQRCode){
      window.CVQRCode.toDataURL(text, cvdQrOptions(text, 1024, 6, 'M'), function(err, url){
        if(!err && url) dl(url);
        else if(canvas) dl(canvas.toDataURL('image/png'));
      });
    } else if(canvas){
      dl(canvas.toDataURL('image/png'));
    }
  });

  // =========================================================================
  // 6c. Fotos para publicar (catálogo completo, departamentos, filtros y ZIP)
  // =========================================================================
  (function initFotos(){
    var root = $('[data-cv2-fotos]', app);
    if(!root) return;
    var data = getFotosData();
    var items = data.items || [];
    var norm = function(v){ return String(v || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
    items.forEach(function(p){ p._q = norm(p.n); });

    var qEl = $('[data-cvgf-q]', root);
    var countEl = $('[data-cvgf-count]', root);
    var chipsWrap = $('[data-cvgf-chips]', root);
    var resWrap = $('[data-cvgf-results]', root);
    var catsWrap = $('[data-cvgf-cats]', root);
    var avFilter = '';

    function cardHtml(p){
      var thumb = (p.i && p.i[0] && p.i[0][0]) ? p.i[0][0] : '';
      var badge = p.m ? '<span class="cv2-pill cv2-pill-warn">Encargo 24 h</span>' : '<span class="cv2-pill cv2-pill-ok">En tienda</span>';
      return '<article class="cv2-foto-card" data-open-promo="' + escapeHtml(String(p.id)) + '">' +
        (thumb ? '<img src="' + escapeHtml(thumb) + '" alt="' + escapeHtml(p.n) + '" loading="lazy">' : '<div class="cv2-foto-ph"></div>') +
        '<div class="cv2-foto-body">' +
          '<div class="cv2-foto-name">' + escapeHtml(p.n) + '</div>' +
          '<div class="cv2-foto-price">' + escapeHtml(p.p || '') + (p.cup ? ' <span>' + escapeHtml(p.cup) + '</span>' : '') + '</div>' +
          '<div class="cv2-foto-meta">' + badge + '</div>' +
        '</div>' +
      '</article>';
    }

    function matchesAv(p){
      if(avFilter === 'tienda') return !p.m;
      if(avFilter === 'pedido') return !!p.m;
      return true;
    }

    function renderCat(details){
      var grid = $('[data-cvgf-grid]', details);
      if(!grid || grid.dataset.loaded === '1') return;
      var cid = Number(details.getAttribute('data-cat') || 0);
      var list = items.filter(function(p){ return (p.c || []).indexOf(cid) !== -1; });
      grid.innerHTML = list.length ? list.map(cardHtml).join('') : '<div class="cv2-empty">Sin productos en esta categoría.</div>';
      grid.dataset.loaded = '1';
    }

    if(catsWrap){
      $$('details[data-cat]', catsWrap).forEach(function(d){
        d.addEventListener('toggle', function(){ if(d.open) renderCat(d); });
      });
    }

    function updateFilter(){
      var q = norm(qEl ? qEl.value.trim() : '');
      var active = !!(q || avFilter);
      if(!active){
        if(resWrap){ resWrap.hidden = true; resWrap.innerHTML = ''; }
        if(catsWrap) catsWrap.hidden = false;
        if(countEl) countEl.textContent = items.length + ' productos';
        return;
      }
      var hits = items.filter(function(p){ return matchesAv(p) && (!q || p._q.indexOf(q) !== -1); });
      if(catsWrap) catsWrap.hidden = true;
      if(resWrap){
        resWrap.hidden = false;
        resWrap.innerHTML = hits.length ? hits.map(cardHtml).join('') : '<div class="cv2-empty" style="grid-column:1/-1">No encontramos productos con ese filtro.</div>';
      }
      if(countEl) countEl.textContent = hits.length + ' de ' + items.length;
    }

    if(qEl) qEl.addEventListener('input', updateFilter);
    if(chipsWrap){
      chipsWrap.addEventListener('click', function(e){
        var btn = e.target.closest('[data-av]');
        if(!btn) return;
        avFilter = btn.getAttribute('data-av') || '';
        $$('[data-av]', chipsWrap).forEach(function(b){ b.classList.toggle('is-on', b === btn); });
        updateFilter();
      });
    }
    root.addEventListener('click', function(e){
      var z = e.target.closest('[data-cvgf-zip]');
      if(z){
        var note = z.parentNode ? z.parentNode.querySelector('[data-cvgf-zip-note]') : null;
        if(note) note.textContent = 'Preparando el ZIP… la primera vez puede tardar unos segundos.';
        toast('Preparando el ZIP de fotos…');
      }
    });
  })();

  window.addEventListener('hashchange', function(){
    var h = (location.hash || '#inicio').replace(/^#/, '');
    if(h) showView(h, { skipHash: true });
  });

  // =========================================================================
  // 7. Initial Route (?promo=<id> or #hash)
  // =========================================================================
  var params = new URLSearchParams(location.search);
  var promoParam = params.get('promo');
  var tabParam = params.get('cvd_tab') || params.get('tab');
  if(promoParam){
    openPromo(promoParam, false);
  } else if(tabParam && !location.hash){
    showView(tabParam, { skipHash: true });
  } else {
    var initial = (location.hash || '#inicio').replace(/^#/, '');
    showView(initial || 'inicio', { skipHash: true });
  }

  // =========================================================================
  // 8. Ronda 5: Bandeja de avisos, Catálogo en vivo, Pa'llá 30s y Por encargo
  // =========================================================================
  function updateBellBadge(count){
    var b = $('#cv2-bell-badge');
    if(!b) return;
    var n = parseInt(count || 0, 10);
    if(n > 0){
      b.textContent = n > 9 ? '9+' : String(n);
      b.hidden = false;
    } else {
      b.hidden = true;
    }
  }

  function loadNotifications(){
    var list = $('#cv2-notifs-list');
    if(!list || !cfg.notificationsUrl) return;
    fetch(cfg.notificationsUrl, {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': cfg.restNonce || '' }
    }).then(function(r){ return r.json(); }).then(function(data){
      var items = (data && data.notifications) ? data.notifications : [];
      updateBellBadge(data && typeof data.unread_count === 'number' ? data.unread_count : 0);
      if(!items.length){
        list.innerHTML = '<div class="cv2-empty">No tienes avisos todavía. Aquí verás pedidos, pagos, novedades y comunicados de Casa Viva.</div>';
        return;
      }
      list.innerHTML = items.map(function(n){
        var cls = 'cv2-notif-row' + (n.read ? '' : ' is-unread');
        var emoji = n.emoji ? '<span class="cv2-notif-ic">' + escapeHtml(n.emoji) + '</span>' : '';
        return '<button type="button" class="' + cls + '" data-notif-id="' + escapeHtml(String(n.id || '')) + '" data-notif-url="' + escapeHtml(String(n.action_url || '')) + '">'
          + emoji
          + '<span class="cv2-notif-body">'
          +   '<span class="cv2-notif-top"><span class="cv2-notif-title">' + escapeHtml(String(n.title || '')) + '</span><span class="cv2-micro">' + escapeHtml(String(n.created_rel || '')) + '</span></span>'
          +   (n.message ? '<span class="cv2-notif-msg">' + escapeHtml(String(n.message)) + '</span>' : '')
          + '</span>'
          + (n.read ? '' : '<span class="cv2-unread-dot" aria-label="Sin leer"></span>')
          + '</button>';
      }).join('');
    }).catch(function(){
      list.innerHTML = '<div class="cv2-empty">No se pudieron cargar los avisos. Intenta de nuevo.</div>';
    });
  }

  function markNotificationRead(id){
    if(!cfg.notificationsReadUrl) return Promise.resolve(false);
    return fetch(cfg.notificationsReadUrl, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
      body: JSON.stringify({ id: id || 'all' })
    }).then(function(r){
      return r.json().catch(function(){ return null; }).then(function(d){
        if(!r.ok || !d || d.ok !== true) return false;
        if(typeof d.unread_count === 'number') updateBellBadge(d.unread_count);
        return true;
      });
    }).catch(function(){ return false; });
  }

  function clearUnreadRow(r){
    r.classList.remove('is-unread');
    var dot = $('.cv2-unread-dot', r);
    if(dot) dot.remove();
  }

  var markAllBtn = $('#cv2-mark-all-read');
  if(markAllBtn){
    markAllBtn.addEventListener('click', function(){
      if(markAllBtn.disabled) return;
      markAllBtn.disabled = true;
      markNotificationRead('all').then(function(ok){
        markAllBtn.disabled = false;
        if(!ok){ toast('No se pudieron marcar los avisos. Intenta de nuevo.'); return; }
        $$('.cv2-notif-row.is-unread', app).forEach(clearUnreadRow);
        toast('Avisos marcados como leídos');
      });
    });
  }

  document.addEventListener('click', function(e){
    var nrow = e.target.closest('[data-notif-id]');
    if(nrow){
      var nid = nrow.dataset.notifId;
      var nurl = nrow.dataset.notifUrl || '';
      var wasUnread = nrow.classList.contains('is-unread');
      clearUnreadRow(nrow);
      markNotificationRead(nid).then(function(ok){
        if(!ok && wasUnread && nrow.isConnected){
          nrow.classList.add('is-unread');
          if(!$('.cv2-unread-dot', nrow)){
            var d = document.createElement('span');
            d.className = 'cv2-unread-dot';
            d.setAttribute('aria-label', 'Sin leer');
            nrow.appendChild(d);
          }
          toast('No se pudo marcar el aviso como leído. Intenta de nuevo.');
        }
      });
      if(nurl){
        try {
          var u = new URL(nurl, location.origin);
          if(u.pathname.indexOf('/area-gestoras') === 0){
            var pParam = u.searchParams.get('promo');
            var tParam = u.searchParams.get('tab');
            if(pParam){ openPromo(pParam, true); return; }
            if(tParam){ showView(tParam); return; }
            if(u.hash){ showView(u.hash.replace(/^#/, '')); return; }
          }
          location.href = nurl;
        } catch(err){}
      }
      return;
    }
    var goFocus = e.target.closest('[data-focus-search="1"]');
    if(goFocus){
      setTimeout(function(){
        var inp = $('#cv2-cat-search');
        if(inp) inp.focus();
      }, 120);
    }
  });

  // --- Catálogo en vivo en Novedades ---
  var catState = { q: '', filter: 'novedades', page: 1, pages: 1, loading: false };
  var catSearch = $('#cv2-cat-search');
  var catList = $('#cv2-cat-list');
  var catMore = $('#cv2-cat-more');
  var catHeading = $('#cv2-cat-heading');
  var catCount = $('#cv2-cat-count');
  var catTimer = null;

  function mergeIntoCatalog(items){
    (items || []).forEach(function(item){
      var found = false;
      for(var i = 0; i < newsCatalog.length; i++){
        if(String(newsCatalog[i].id) === String(item.id)){
          newsCatalog[i] = item;
          found = true;
          break;
        }
      }
      if(!found) newsCatalog.push(item);
    });
  }

  function renderCatalogCard(p){
    var pillCls = p.stock_kind === 'out' ? 'cv2-pill-err' : (p.stock_kind === 'low' ? 'cv2-pill-warn' : 'cv2-pill-ok');
    var priceTxt = '$' + Number(p.price || 0).toFixed(2).replace(/\.00$/, '') + ' USD';
    var quickCopy = p.name + ' — ' + priceTxt + '\n' + p.url;
    return '<article class="cv2-news-card">'
      + '<div class="cv2-news-top" data-open-promo="' + escapeHtml(String(p.id)) + '">'
      +   '<img class="cv2-news-img" src="' + escapeHtml(p.thumb || p.image || '') + '" alt="" loading="lazy">'
      +   '<div class="cv2-news-info">'
      +     '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">'
      +       '<span class="cv2-pill ' + pillCls + '" style="height:20px;font-size:11px;padding:0 8px">' + escapeHtml(p.stock_badge || 'Disponible') + '</span>'
      +       (p.video_url ? '<span class="cv2-pill" style="height:20px;font-size:11px;padding:0 8px">Vídeo</span>' : '')
      +     '</div>'
      +     '<div class="cv2-news-title">' + escapeHtml(p.name || '') + '</div>'
      +     '<div><span class="cv2-news-price">' + escapeHtml(priceTxt) + '</span></div>'
      +   '</div>'
      + '</div>'
      + '<div class="cv2-news-actions">'
      +   '<button type="button" class="cv2-btn cv2-btn-white cv2-btn-xs" data-copy="' + escapeHtml(quickCopy) + '" data-copy-label="Texto copiado">Copiar texto</button>'
      +   '<button type="button" class="cv2-btn cv2-btn-xs" data-open-promo="' + escapeHtml(String(p.id)) + '">Fotos y publicar</button>'
      + '</div>'
      + '</article>';
  }

  function fetchCatalog(append){
    if(!cfg.catalogUrl || !catList || catState.loading) return;
    catState.loading = true;
    if(!append) catList.style.opacity = '0.55';
    var url = cfg.catalogUrl
      + '?filter=' + encodeURIComponent(catState.filter)
      + '&q=' + encodeURIComponent(catState.q)
      + '&page=' + encodeURIComponent(String(catState.page));
    fetch(url, {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': cfg.restNonce || '' }
    }).then(function(r){ return r.json(); }).then(function(data){
      catState.loading = false;
      catList.style.opacity = '1';
      var items = (data && data.items) ? data.items : [];
      catState.pages = (data && data.pages) ? data.pages : 1;
      mergeIntoCatalog(items);
      if(catCount) catCount.textContent = String((data && data.total) || 0) + ' productos';
      var labels = { novedades: 'Listos para publicar hoy', available: 'Disponibles ahora', low: 'Últimas unidades', out: 'Agotados' };
      if(catHeading) catHeading.textContent = catState.q ? ('Resultados para «' + catState.q + '»') : (labels[catState.filter] || 'Catálogo');
      var html = items.map(renderCatalogCard).join('');
      if(append){
        catList.insertAdjacentHTML('beforeend', html);
      } else {
        catList.innerHTML = html || '<div class="cv2-empty">No encontramos productos con ese filtro.</div>';
      }
      if(catMore) catMore.hidden = catState.page >= catState.pages;
    }).catch(function(){
      catState.loading = false;
      catList.style.opacity = '1';
    });
  }

  $$('[data-cat-filter]', app).forEach(function(btn){
    btn.addEventListener('click', function(){
      catState.filter = btn.dataset.catFilter || 'novedades';
      catState.page = 1;
      $$('[data-cat-filter]', app).forEach(function(b){ b.classList.toggle('is-on', b === btn); });
      fetchCatalog(false);
    });
  });

  if(catSearch){
    catSearch.addEventListener('input', function(){
      clearTimeout(catTimer);
      catTimer = setTimeout(function(){
        catState.q = catSearch.value.trim();
        catState.page = 1;
        fetchCatalog(false);
      }, 260);
    });
  }

  if(catMore){
    catMore.addEventListener('click', function(){
      if(catState.page < catState.pages){
        catState.page++;
        fetchCatalog(true);
      }
    });
  }

  // --- Por encargo (Bajo pedido) ---
  var bpForm = $('#cv2-bp-form');
  if(bpForm){
    bpForm.addEventListener('submit', function(e){
      e.preventDefault();
      if(!cfg.bajoPedidoUrl) return;
      var prod = ($('#cv2-bp-product') ? $('#cv2-bp-product').value : '').trim();
      var det  = ($('#cv2-bp-details') ? $('#cv2-bp-details').value : '').trim();
      if(prod.length < 2){ toast('Escribe qué producto busca tu cliente'); return; }
      var btn = $('#cv2-bp-submit');
      if(btn){ btn.disabled = true; btn.textContent = 'Enviando...'; }
      fetch(cfg.bajoPedidoUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.restNonce || '' },
        body: JSON.stringify({ product: prod, details: det })
      }).then(function(r){ return r.json(); }).then(function(data){
        if(btn){ btn.disabled = false; btn.textContent = 'Enviar consulta'; }
        if(!data || !data.ok){ toast((data && data.message) || 'No se pudo enviar'); return; }
        bpForm.reset();
        toast('Consulta enviada a Operaciones');
        var list = $('#cv2-bp-list');
        var cnt  = $('#cv2-bp-count');
        var reqs = data.requests || [];
        if(cnt) cnt.textContent = String(reqs.length);
        if(list){
          list.innerHTML = reqs.map(function(r){
            var st = r.status || 'en_consulta';
            var lbl = st === 'confirmado' ? 'Confirmado' : (st === 'cotizado' ? 'Cotizado' : 'En consulta');
            var cls = st === 'confirmado' ? 'cv2-pill-ok' : (st === 'cotizado' ? 'cv2-pill-accent' : 'cv2-pill-warn');
            return '<div class="cv2-card" style="padding:13px 14px;margin-bottom:8px">'
              + '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">'
              +   '<div style="font-size:14.5px;font-weight:500">' + escapeHtml(r.product || '') + '</div>'
              +   '<span class="cv2-pill ' + cls + '">' + escapeHtml(lbl) + '</span>'
              + '</div>'
              + (r.details ? '<div class="cv2-muted" style="margin-top:4px">' + escapeHtml(r.details) + '</div>' : '')
              + (r.reply ? '<div style="margin-top:6px;padding:8px 10px;background:#FFFFFF;border-radius:10px;font-size:13px">' + escapeHtml(r.reply) + '</div>' : '')
              + '<div class="cv2-micro" style="margin-top:6px">' + escapeHtml(r.created_rel || 'Ahora') + '</div>'
              + '</div>';
          }).join('');
        }
      }).catch(function(){
        if(btn){ btn.disabled = false; btn.textContent = 'Enviar consulta'; }
        toast('Error de conexión. Intenta de nuevo.');
      });
    });
  }

  // --- Refresco en vivo Pa'llá cada 30 s solo en Pedidos visibles ---
  var pallaPollTimer = null;
  function pollOrdersLive(){
    if(!cfg.ordersLiveUrl || document.visibilityState !== 'visible') return;
    var pedView = $('[data-view="pedidos"]', app);
    if(!pedView || !pedView.classList.contains('is-active')) return;
    fetch(cfg.ordersLiveUrl, {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': cfg.restNonce || '' }
    }).then(function(r){ return r.json(); }).then(function(data){
      var map = (data && data.orders) ? data.orders : {};
      Object.keys(map).forEach(function(oid){
        var card = $('[data-order-id="' + oid + '"]', app);
        if(!card) return;
        var info = map[oid];
        var box = $('[data-palla-box]', card);
        if(box && info && info.palla){
          var stEl = $('[data-palla-step]', box);
          var msEl = $('[data-palla-messenger]', box);
          var etEl = $('[data-palla-eta]', box);
          var lvEl = $('[data-palla-live]', box);
          if(stEl && info.palla.step) stEl.textContent = info.palla.step;
          if(msEl) msEl.textContent = info.palla.messenger ? ('Mensajero: ' + info.palla.messenger) : 'Asignando mensajero en Pa\'llá';
          if(etEl){ etEl.textContent = info.palla.eta || ''; etEl.hidden = !info.palla.eta; }
          if(lvEl){ lvEl.hidden = !info.palla.live; }
        }
      });
    }).catch(function(){});
  }

  function startPallaPolling(){
    clearInterval(pallaPollTimer);
    pallaPollTimer = setInterval(pollOrdersLive, 30000);
  }
  startPallaPolling();

  // =========================================================================
  // 27-dic-2026 (Ernesto): Editar pedido / Cancelar pedido desde la tarjeta (solo pedidos activos editables).
  // =========================================================================
  (function(){
    var pc = window.cvgaPedidos || {};
    var base = pc.base || ((window.cvgaV2 && cvgaV2.restBase) ? cvgaV2.restBase : '/wp-json/casa-viva/v1/gestora/');
    var nonce = pc.nonce || cfg.restNonce || '';
    if(!document.querySelector('[data-view="pedidos"]')) return;

    function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function api(path, method, body){
      var opt = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce } };
      if(body){ opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
      return fetch(base + path, opt).then(function(r){
        return r.json().catch(function(){ return {}; }).then(function(j){ return { ok: r.ok, status: r.status, data: j || {} }; });
      });
    }
    function errMsg(res){
      if(res.status === 401) return 'Tu sesión caducó. Actualiza la página y vuelve a probar.';
      return (res.data && res.data.message) ? res.data.message : 'No se pudo completar. Vuelve a probar.';
    }
    var bg = null;
    function closeSheet(){ if(bg){ bg.hidden = true; } }
    function sheet(html){
      if(!bg){
        bg = document.createElement('div');
        bg.className = 'cv2-modal-bg';
        bg.id = 'cv2-oa-modal';
        bg.hidden = true;
        document.body.appendChild(bg);
        bg.addEventListener('click', function(e){ if(e.target === bg || e.target.closest('[data-oa-close]')) closeSheet(); });
      }
      bg.innerHTML = '<div class="cv2-modal cv2-oa-modal" role="dialog" aria-modal="true">' + html + '</div>';
      bg.hidden = false;
      return bg;
    }
    function cardOf(id){ return document.querySelector('.cv2-order-card[data-order-id="' + id + '"]'); }

    function openEdit(id){
      sheet('<h2 class="cv2-oa-title">Editar pedido</h2><p class="cv2-oa-sub">Cargando datos…</p>');
      api('pedido/' + id + '/datos').then(function(res){
        if(!res.ok){ sheet('<h2 class="cv2-oa-title">Editar pedido</h2><p class="cv2-oa-err">' + esc(errMsg(res)) + '</p><div class="cv2-oa-actions"><button type="button" class="cv2-btn cv2-btn-sec" data-oa-close>Cerrar</button></div>'); return; }
        var d = res.data;
        if(!d.canChange){ sheet('<h2 class="cv2-oa-title">Editar pedido #' + esc(d.number) + '</h2><p class="cv2-oa-err">' + esc(d.blockReason || 'Este pedido ya no se puede cambiar.') + '</p><div class="cv2-oa-actions"><button type="button" class="cv2-btn cv2-btn-sec" data-oa-close>Cerrar</button></div>'); return; }
        var h = '<h2 class="cv2-oa-title">Editar pedido #' + esc(d.number) + '</h2>'
          + '<p class="cv2-oa-sub">Cambia los datos del cliente. Los precios y tu comisión no cambian.</p>'
          + '<span class="cv2-oa-modality">' + esc(d.modality) + '</span>'
          + '<div class="cv2-oa-field"><label for="cv2-oa-name">Nombre del cliente</label><input id="cv2-oa-name" type="text" autocomplete="name" value="' + esc(d.name) + '"></div>'
          + '<div class="cv2-oa-field"><label for="cv2-oa-phone">Móvil del cliente</label><input id="cv2-oa-phone" type="tel" inputmode="tel" autocomplete="tel" value="' + esc(d.phone) + '"></div>';
        if(!d.pickup){
          h += '<div class="cv2-oa-field"><label for="cv2-oa-address">Dirección de entrega</label><input id="cv2-oa-address" type="text" autocomplete="street-address" value="' + esc(d.address) + '"></div>'
            + '<div class="cv2-oa-field"><label for="cv2-oa-muni">Municipio</label><input id="cv2-oa-muni" type="text" value="' + esc(d.municipality) + '"></div>';
        }
        h += '<div class="cv2-oa-field"><label for="cv2-oa-note">Nota del pedido</label><textarea id="cv2-oa-note">' + esc(d.note) + '</textarea></div>'
          + '<p class="cv2-oa-err" data-oa-err hidden></p>'
          + '<div class="cv2-oa-actions"><button type="button" class="cv2-btn cv2-btn-sec" data-oa-close>Volver</button><button type="button" class="cv2-btn" data-oa-save>Guardar cambios</button></div>';
        var m = sheet(h);
        m.querySelector('[data-oa-save]').addEventListener('click', function(){
          var btn = this, err = m.querySelector('[data-oa-err]');
          var body = {
            name: m.querySelector('#cv2-oa-name').value,
            phone: m.querySelector('#cv2-oa-phone').value,
            note: m.querySelector('#cv2-oa-note').value
          };
          if(!d.pickup){
            body.address = m.querySelector('#cv2-oa-address').value;
            body.municipality = m.querySelector('#cv2-oa-muni').value;
          }
          btn.disabled = true; btn.textContent = 'Guardando…';
          api('pedido/' + id + '/editar', 'POST', body).then(function(r2){
            if(!r2.ok){ err.textContent = errMsg(r2); err.hidden = false; btn.disabled = false; btn.textContent = 'Guardar cambios'; return; }
            applyEdit(id, r2.data);
            closeSheet();
            toast(r2.data.message || 'Pedido actualizado');
          }).catch(function(){ err.textContent = 'Sin conexión. Vuelve a probar.'; err.hidden = false; btn.disabled = false; btn.textContent = 'Guardar cambios'; });
        });
      }).catch(function(){ toast('Sin conexión. Vuelve a probar.'); closeSheet(); });
    }

    function applyEdit(id, d){
      var card = cardOf(id);
      if(!card) return;
      var sub = card.querySelector('.cv2-order-sub');
      if(sub){
        var parts = sub.textContent.split(' · ');
        if(parts.length >= 3){ parts[2] = d.client || parts[2]; sub.textContent = parts.slice(0, 3).join(' · ') + (parts.length > 3 ? ' · ' + parts.slice(3).join(' · ') : ''); }
      }
      var vb = card.querySelector('[data-open-vale]');
      if(vb){
        try{
          var v = JSON.parse(vb.dataset.openVale);
          v.client = d.client || v.client;
          if(!d.pickup){ v.address = [d.address, d.municipality].filter(Boolean).join(', '); }
          var digits = String(d.phone || '').replace(/\D+/g, '');
          if(digits){ if(digits.length === 8) digits = '53' + digits; v.client_phone = digits; }
          vb.dataset.openVale = JSON.stringify(v);
        }catch(e){}
      }
    }

    function openCancel(id, number){
      var h = '<h2 class="cv2-oa-title">¿Cancelar el pedido #' + esc(number) + '?</h2>'
        + '<p class="cv2-oa-sub">El producto volverá al stock de la tienda. Si fue un error, avísale a la tienda.</p>'
        + '<div class="cv2-oa-chips">'
        + '<button type="button" class="cv2-oa-chip" data-oa-reason="Cliente desistió">Cliente desistió</button>'
        + '<button type="button" class="cv2-oa-chip" data-oa-reason="Error en los datos">Error en los datos</button>'
        + '</div>'
        + '<div class="cv2-oa-field"><label for="cv2-oa-why">Motivo (opcional)</label><input id="cv2-oa-why" type="text" maxlength="200" placeholder="Escribe el motivo"></div>'
        + '<p class="cv2-oa-err" data-oa-err hidden></p>'
        + '<div class="cv2-oa-actions"><button type="button" class="cv2-btn cv2-btn-sec" data-oa-close>Volver</button><button type="button" class="cv2-btn cv2-oa-danger" data-oa-cancel>Sí, cancelar pedido</button></div>';
      var m = sheet(h);
      m.querySelectorAll('[data-oa-reason]').forEach(function(c){
        c.addEventListener('click', function(){ m.querySelector('#cv2-oa-why').value = c.dataset.oaReason; });
      });
      m.querySelector('[data-oa-cancel]').addEventListener('click', function(){
        var btn = this, err = m.querySelector('[data-oa-err]');
        btn.disabled = true; btn.textContent = 'Cancelando…';
        api('pedido/' + id + '/anular', 'POST', { reason: m.querySelector('#cv2-oa-why').value }).then(function(res){
          if(!res.ok){ err.textContent = errMsg(res); err.hidden = false; btn.disabled = false; btn.textContent = 'Sí, cancelar pedido'; return; }
          markCancelled(id);
          closeSheet();
          toast(res.data.message || 'Pedido cancelado');
        }).catch(function(){ err.textContent = 'Sin conexión. Vuelve a probar.'; err.hidden = false; btn.disabled = false; btn.textContent = 'Sí, cancelar pedido'; });
      });
    }

    function markCancelled(id){
      var card = cardOf(id);
      if(!card) return;
      card.classList.add('is-cancelled');
      card.dataset.orderGroup = 'all';
      var pill = card.querySelector('.cv2-order-top .cv2-pill');
      if(pill){ pill.className = 'cv2-pill cv2-pill-err'; pill.textContent = 'Cancelado'; }
      var track = card.querySelector('.cv2-track');
      if(track) track.hidden = true;
      var manage = card.querySelector('[data-order-manage]');
      if(manage) manage.hidden = true;
      var actions = card.querySelector('.cv2-order-actions');
      if(actions) actions.hidden = true;
      var on = document.querySelector('[data-order-filter].is-on');
      var f = on ? on.dataset.orderFilter : 'active';
      var visible = (f === 'all') || (f === 'pickup' && card.dataset.pickup === '1');
      card.hidden = !visible;
      var any = Array.prototype.some.call(document.querySelectorAll('.cv2-order-card'), function(c){ return !c.hidden; });
      var emp = document.getElementById('cv2-orders-empty');
      if(emp) emp.hidden = any;
    }

    document.addEventListener('click', function(e){
      var eb = e.target.closest('[data-cv2-edit-order]');
      if(eb){ e.preventDefault(); openEdit(eb.dataset.cv2EditOrder); return; }
      var cb = e.target.closest('[data-cv2-cancel-order]');
      if(cb){ e.preventDefault(); openCancel(cb.dataset.cv2CancelOrder, cb.dataset.number || cb.dataset.cv2CancelOrder); }
    });
    document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeSheet(); });
  })();

  /* ==================== FASE 2: CLIENTES, RECUPERAR PEDIDO Y QUERY PARAMS ==================== */
  (function initFase2() {
    // 1. Buscador instantáneo de Mis clientes
    var clientSearch = $('[data-cv2-client-search]', app);
    if (clientSearch) {
      var clientRows = $$('[data-cv2-client]', app);
      var clientEmpty = $('[data-cv2-client-empty]', app);
      clientSearch.addEventListener('input', function () {
        var q = String(clientSearch.value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
        var visible = 0;
        clientRows.forEach(function (row) {
          var hay = (row.getAttribute('data-cv2-client') || '').indexOf(q) !== -1;
          row.hidden = !hay;
          if (hay) visible++;
        });
        if (clientEmpty) clientEmpty.hidden = visible > 0;
      });
    }

    // 2. Recuperar pedido cancelado (CVD_Gestora_Pedidos REST /pedido/{id}/recuperar)
    app.addEventListener('click', function (ev) {
      var btn = ev.target && ev.target.closest ? ev.target.closest('[data-cv2-recover-order]') : null;
      if (!btn) return;
      var orderId = btn.getAttribute('data-cv2-recover-order');
      var orderNum = btn.getAttribute('data-number') || orderId;
      var api = window.cvgaPedidos || null;
      if (!api || !api.base || !api.nonce) {
        if (typeof toast === 'function') toast('No se puede recuperar el pedido ahora.');
        return;
      }
      if (!window.confirm('¿Recuperar el pedido #' + orderNum + ' y volverlo a poner activo?')) return;
      btn.disabled = true;
      var prevText = btn.textContent;
      btn.textContent = 'Recuperando…';
      var reqId = 'rec-' + orderId + '-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
      fetch(api.base + 'pedido/' + encodeURIComponent(orderId) + '/recuperar', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': api.nonce
        },
        body: JSON.stringify({ requestId: reqId })
      })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
        .then(function (res) {
          if (res.ok && res.data && res.data.ok) {
            if (typeof toast === 'function') toast(res.data.message || 'Pedido #' + orderNum + ' recuperado.');
            setTimeout(function () {
              window.location.hash = '#pedidos';
              window.location.reload();
            }, 900);
          } else {
            btn.disabled = false;
            btn.textContent = prevText;
            var msg = (res.data && res.data.message) ? res.data.message : 'No se pudo recuperar el pedido.';
            if (typeof toast === 'function') toast(msg);
          }
        })
        .catch(function () {
          btn.disabled = false;
          btn.textContent = prevText;
          if (typeof toast === 'function') toast('Error de conexión al recuperar el pedido.');
        });
    });

    // 3. Abrir vista correcta si viene query param tras POST/GET (?cliente=, ?mensajero=, ?mensajeria=, ?cadena=, ?cvc_mes=)
    try {
      var sp = new URLSearchParams(window.location.search);
      if (!window.location.hash || window.location.hash === '#inicio') {
        if (sp.has('cliente')) showView('clientes', { push: false });
        else if (sp.has('mensajeria') || sp.has('mensajero') || sp.has('cadena')) showView('pedidos', { push: false });
        else if (sp.has('cvc_mes')) showView('contabilidad', { push: false });
      }
    } catch (e) {}
  })();

})();
