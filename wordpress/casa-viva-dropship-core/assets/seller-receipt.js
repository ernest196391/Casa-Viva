(function(global){
  'use strict';

  function fmtUsd(n){
    return 'USD ' + Number(n || 0).toFixed(2);
  }

  function fmtCup(n){
    var v = Math.round(Number(n || 0));
    var s = String(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (v < 0 ? '-' : '') + s + ' CUP';
  }

  function fmtInt(n){
    var v = Math.round(Number(n || 0));
    return String(v).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function cleanVariant(raw){
    var s = String(raw || '').trim();
    if (!s) return '';
    var idx = s.indexOf(':');
    if (idx > 0) {
      var l = s.slice(0, idx).trim();
      var r = s.slice(idx + 1).trim();
      if (!r) return l;
      var ll = l.toLowerCase(), rl = r.toLowerCase();
      if (/^(modelo|diseño|diseno|opción|opcion|variante|color|talla|tamaño|tamano)$/.test(ll) || rl.indexOf(ll) === 0) {
        return r;
      }
    }
    return s;
  }

  function buildWaText(r, mode){
    var lines = [];
    if (mode === 'seller') {
      lines.push('Hola ' + (r.buyer || 'cliente') + ', aquí tienes el comprobante de tu pedido ' + (r.folio || ('#' + r.id)) + ' en ' + (r.brandName || 'la tienda') + ':');
    } else {
      lines.push('Hola ' + (r.brandName || 'tienda') + ', acabo de hacer el pedido ' + (r.folio || ('#' + r.id)) + ':');
    }
    if (r.dateCuba) lines.push('Fecha: ' + r.dateCuba);
    if (mode !== 'seller' && r.buyer) lines.push('Cliente: ' + r.buyer);
    lines.push('');
    (r.lines || []).forEach(function(ln){
      var v = cleanVariant(ln.variant || ln.vlabel || '');
      var desc = (ln.title || 'Producto') + (v ? ' — ' + v : '') + ' × ' + (ln.qty || 1) + ' = ' + fmtUsd(ln.total);
      lines.push('• ' + desc);
    });
    lines.push('');
    lines.push('Subtotal: ' + fmtUsd(r.subtotal != null ? r.subtotal : r.total));
    var disc = Number(r.discount || 0);
    lines.push('Descuento: ' + fmtUsd(disc) + (disc > 0 && r.coupon ? ' (' + r.coupon + ')' : ''));
    lines.push('Entrega: ' + (r.deliveryWa || r.deliveryLabel || 'Por coordinar'));
    if (r.deliveryAddress) lines.push('Dirección: ' + r.deliveryAddress);
    var totLine = 'Total: ' + fmtUsd(r.total);
    if (Number(r.rate || 0) > 0 && Number(r.totalCup || 0) > 0) {
      totLine += ' (' + fmtCup(r.totalCup) + ')';
    }
    lines.push(totLine);
    if (Number(r.rate || 0) > 0) {
      lines.push((r.rateSource || 'Tasa ElToque') + ': ' + fmtInt(r.rate) + ' CUP por USD');
    }
    lines.push('Pago: ' + (r.paymentLabel || 'Efectivo') + ' · ' + (r.paymentVerified ? 'Pagado' : (r.status === 'cancelado' ? 'Cancelado' : 'Pendiente')));
    lines.push('Estado: ' + (r.statusLabel || 'Nuevo'));
    if (r.publicNote) lines.push('Nota: ' + r.publicNote);
    if (r.trackUrl) lines.push('Seguimiento y vale: ' + r.trackUrl);
    return lines.join('\n');
  }

  function waUrl(phone, text){
    var p = String(phone || '').replace(/\D+/g, '');
    if (p.length === 8 && p[0] === '5') p = '53' + p;
    var base = p ? ('https://wa.me/' + p) : 'https://wa.me/';
    return base + '?text=' + encodeURIComponent(text);
  }

  function openWaClient(r){
    var txt = buildWaText(r, 'client');
    window.open(waUrl(r.storePhone || '', txt), '_blank', 'noopener');
    return txt;
  }

  function openWaSeller(r, buyerPhone){
    var txt = buildWaText(r, 'seller');
    window.open(waUrl(buyerPhone || r.buyerPhone || '', txt), '_blank', 'noopener');
    return txt;
  }

  function renderQr(canvas, url, size){
    if (!canvas || !url || !global.CVQRCode) return Promise.resolve();
    return global.CVQRCode.toCanvas(canvas, String(url), {
      width: size || 120,
      margin: 4,
      errorCorrectionLevel: 'M',
      color: { dark: '#0F172A', light: '#FFFFFF' }
    });
  }

  function loadImage(src){
    return new Promise(function(resolve){
      if (!src) { resolve(null); return; }
      var img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = function(){ resolve(img); };
      img.onerror = function(){ resolve(null); };
      img.src = src;
    });
  }

  function wrapLines(ctx, text, maxW){
    var words = String(text || '').split(/\s+/);
    var out = [], cur = '';
    words.forEach(function(w){
      if (!w) return;
      var test = cur ? cur + ' ' + w : w;
      if (ctx.measureText(test).width > maxW && cur) {
        out.push(cur); cur = w;
      } else { cur = test; }
    });
    if (cur) out.push(cur);
    return out.length ? out : [''];
  }

  function roundRectPath(ctx, x, y, w, h, r){
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function buildPngCanvas(r){
    var W = 1080;
    var PAD = 72;
    var innerW = W - PAD * 2;
    var brandColor = r.brandColor || '#21211C';
    var font = '-apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif';

    var qrCanvas = document.createElement('canvas');
    var qrPromise = global.CVQRCode && r.trackUrl
      ? global.CVQRCode.toCanvas(qrCanvas, String(r.trackUrl), { width: 220, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#0F172A', light: '#FFFFFF' } })
      : Promise.resolve();

    return Promise.all([loadImage(r.brandLogo || r.brandAvatar || ''), qrPromise]).then(function(res){
      var logoImg = res[0];
      // Medir altura dinámica
      var tmp = document.createElement('canvas');
      tmp.width = W; tmp.height = 2400;
      var mctx = tmp.getContext('2d');

      var itemBlocks = (r.lines || []).map(function(ln){
        mctx.font = '700 34px ' + font;
        var tLines = wrapLines(mctx, ln.title || 'Producto', innerW - 240);
        var v = cleanVariant(ln.variant || ln.vlabel || '');
        var sub = (v ? v + ' × ' : 'Cantidad: ') + (ln.qty || 1);
        return { tLines: tLines, sub: sub, price: fmtUsd(ln.total) };
      });

      var rules = (r.rulesShort && r.rulesShort.length) ? r.rulesShort : ['Conserva este vale como comprobante de tu pedido.'];
      mctx.font = '400 26px ' + font;
      var ruleLines = [];
      rules.forEach(function(rl){
        wrapLines(mctx, rl, innerW - 260).forEach(function(l){ ruleLines.push(l); });
      });

      var noteLines = [];
      if (r.publicNote) {
        mctx.font = '400 26px ' + font;
        noteLines = wrapLines(mctx, 'Nota: ' + r.publicNote, innerW - 44);
      }

      var H = 430; // header + logo + brand + addr + seal + hr
      H += 148; // folio + date + client + hr
      itemBlocks.forEach(function(b){ H += b.tLines.length * 42 + 46; });
      H += 44; // hr
      H += 50; // subtotal
      if (Number(r.discount || 0) > 0) H += 48;
      H += 50; // entrega
      if (r.deliveryMode === 'envio' && r.deliveryAddress) H += 50;
      H += 126; // total + cup
      if (noteLines.length) H += noteLines.length * 36 + 56;
      H += 48; // dashed hr
      H += Math.max(270, ruleLines.length * 38 + 40);
      H += 72; // bottom pad

      var cv = document.createElement('canvas');
      cv.width = W; cv.height = H;
      var ctx = cv.getContext('2d');

      // Fondo blanco puro
      ctx.fillStyle = '#FFFFFF';
      ctx.fillRect(0, 0, W, H);

      // Marco sutil
      roundRectPath(ctx, 24, 24, W - 48, H - 48, 36);
      ctx.strokeStyle = '#E2E8F0';
      ctx.lineWidth = 2;
      ctx.stroke();

      var y = 84;
      // Logo circular 170px
      var lr = 85, lx = W / 2, ly = y + lr;
      ctx.save();
      ctx.beginPath();
      ctx.arc(lx, ly, lr, 0, Math.PI * 2);
      ctx.closePath();
      ctx.fillStyle = '#F1F5F9';
      ctx.fill();
      ctx.clip();
      if (logoImg) {
        ctx.drawImage(logoImg, lx - lr, ly - lr, lr * 2, lr * 2);
      } else {
        ctx.fillStyle = brandColor;
        ctx.font = '800 56px ' + font;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(String(r.brandName || 'T').slice(0, 2).toUpperCase(), lx, ly);
      }
      ctx.restore();

      y += lr * 2 + 48;
      // Nombre marca
      ctx.fillStyle = brandColor;
      ctx.font = '800 54px ' + font;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'alphabetic';
      ctx.fillText(r.brandName || 'Tienda', W / 2, y);

      if (r.storeAddress) {
        y += 40;
        ctx.fillStyle = '#64748B';
        ctx.font = '400 28px ' + font;
        ctx.fillText(r.storeAddress, W / 2, y);
      }

      // Sello pago
      y += 30;
      var sealTxt = (r.paymentSeal || 'PENDIENTE') + ' · ' + (r.paymentLabel || 'Efectivo');
      ctx.font = '800 28px ' + font;
      var sw = ctx.measureText(sealTxt).width + 64;
      var sh = 56;
      var sBg = r.paymentSeal === 'PAGADO' ? '#DCFCE7' : (r.paymentSeal === 'CANCELADO' ? '#FEE2E2' : '#FEF3C7');
      var sFg = r.paymentSeal === 'PAGADO' ? '#15803D' : (r.paymentSeal === 'CANCELADO' ? '#B91C1C' : '#B45309');
      roundRectPath(ctx, (W - sw) / 2, y, sw, sh, 28);
      ctx.fillStyle = sBg;
      ctx.fill();
      ctx.fillStyle = sFg;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(sealTxt, W / 2, y + sh / 2 + 1);

      y += sh + 34;
      // Línea divisora
      function hr(dashed){
        ctx.save();
        ctx.beginPath();
        if (dashed) ctx.setLineDash([10, 10]);
        ctx.moveTo(PAD, y);
        ctx.lineTo(W - PAD, y);
        ctx.strokeStyle = dashed ? '#CBD5E1' : '#E2E8F0';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.restore();
        y += 36;
      }

      hr(false);

      // Folio, fecha, cliente
      ctx.textAlign = 'left';
      ctx.textBaseline = 'alphabetic';
      ctx.fillStyle = '#0F172A';
      ctx.font = '800 36px ' + font;
      ctx.fillText('Vale ' + (r.folio || ('#' + r.id)), PAD, y);
      y += 40;
      ctx.fillStyle = '#64748B';
      ctx.font = '400 28px ' + font;
      ctx.fillText(r.dateCuba || '', PAD, y);
      y += 40;
      ctx.fillStyle = '#0F172A';
      ctx.font = '700 28px ' + font;
      ctx.fillText('Cliente: ', PAD, y);
      var clw = ctx.measureText('Cliente: ').width;
      ctx.font = '400 28px ' + font;
      ctx.fillStyle = '#334155';
      ctx.fillText(r.buyer || 'Cliente', PAD + clw, y);
      y += 28;

      hr(false);

      // Artículos
      itemBlocks.forEach(function(b){
        ctx.fillStyle = '#0F172A';
        ctx.font = '700 34px ' + font;
        ctx.textAlign = 'left';
        b.tLines.forEach(function(tl, idx){
          ctx.fillText(tl, PAD, y + idx * 42);
        });
        ctx.textAlign = 'right';
        ctx.fillText(b.price, W - PAD, y);
        y += b.tLines.length * 42;
        ctx.textAlign = 'left';
        ctx.fillStyle = '#64748B';
        ctx.font = '400 28px ' + font;
        ctx.fillText(b.sub, PAD, y + 4);
        y += 44;
      });

      y -= 8;
      hr(false);

      // Subtotal, descuento, entrega
      function kvRow(k, v, boldVal, color){
        ctx.textAlign = 'left';
        ctx.fillStyle = color || '#0F172A';
        ctx.font = '500 30px ' + font;
        ctx.fillText(k, PAD, y);
        ctx.textAlign = 'right';
        ctx.fillStyle = color || (boldVal ? '#0F172A' : '#64748B');
        ctx.font = (boldVal ? '700' : '400') + ' 30px ' + font;
        ctx.fillText(v, W - PAD, y);
        y += 48;
      }

      kvRow('Subtotal', fmtUsd(r.subtotal != null ? r.subtotal : r.total), true);
      if (Number(r.discount || 0) > 0) {
        kvRow('Descuento' + (r.coupon ? ' (' + r.coupon + ')' : ''), '−' + fmtUsd(r.discount), true, '#15803D');
      }
      kvRow('Entrega', r.deliveryLabel || 'Por coordinar', false);
      if (r.deliveryMode === 'envio' && r.deliveryAddress) {
        kvRow('Dirección', String(r.deliveryAddress).slice(0, 44), false);
      }

      // Total grande
      y += 18;
      ctx.textAlign = 'left';
      ctx.fillStyle = '#0F172A';
      ctx.font = '800 46px ' + font;
      ctx.fillText('Total', PAD, y);
      ctx.textAlign = 'right';
      ctx.fillText(fmtUsd(r.total), W - PAD, y);
      y += 42;
      ctx.textAlign = 'left';
      ctx.fillStyle = '#64748B';
      ctx.font = '400 28px ' + font;
      if (Number(r.rate || 0) > 0) {
        ctx.fillText(fmtCup(r.totalCup) + ' · ' + (r.rateSource || 'Tasa ElToque') + ' ' + fmtInt(r.rate) + ' CUP', PAD, y);
      } else {
        ctx.fillText('Conversión no registrada', PAD, y);
      }
      y += 28;

      if (noteLines.length) {
        y += 12;
        var nh = noteLines.length * 36 + 30;
        roundRectPath(ctx, PAD, y, innerW, nh, 16);
        ctx.fillStyle = '#F8FAFC';
        ctx.fill();
        ctx.strokeStyle = '#E2E8F0';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        ctx.fillStyle = '#334155';
        ctx.font = '400 26px ' + font;
        noteLines.forEach(function(nl, i){ ctx.fillText(nl, PAD + 22, y + 36 + i * 36); });
        y += nh + 24;
      }

      y += 10;
      hr(true);

      // Pie: reglas a la izquierda, QR a la derecha
      var footTop = y;
      ctx.textAlign = 'left';
      ctx.fillStyle = '#475569';
      ctx.font = '400 26px ' + font;
      ruleLines.forEach(function(rl, i){
        ctx.fillText(rl, PAD, footTop + 42 + i * 38);
      });

      if (qrCanvas.width > 0) {
        var qs = 210;
        var qx = W - PAD - qs;
        ctx.drawImage(qrCanvas, qx, footTop - 4, qs, qs);
        ctx.textAlign = 'center';
        ctx.fillStyle = '#64748B';
        ctx.font = '500 24px ' + font;
        ctx.fillText('Seguir pedido', qx + qs / 2, footTop + qs + 26);
      }

      return cv;
    });
  }

  function downloadPng(r){
    return buildPngCanvas(r).then(function(cv){
      var fname = 'vale-' + String(r.slug || 'tienda').replace(/[^a-z0-9-]/gi, '') + '-' + String(r.id || 'pedido') + '.png';
      return new Promise(function(resolve, reject){
        if (cv.toBlob) {
          cv.toBlob(function(blob){
            if (!blob) { reject(new Error('PNG vacío')); return; }
            var u = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = u; a.download = fname;
            document.body.appendChild(a);
            a.click();
            setTimeout(function(){ URL.revokeObjectURL(u); a.remove(); resolve(fname); }, 300);
          }, 'image/png');
        } else {
          var a = document.createElement('a');
          a.href = cv.toDataURL('image/png'); a.download = fname;
          document.body.appendChild(a); a.click(); a.remove();
          resolve(fname);
        }
      });
    });
  }

  global.CVSellerReceipt = {
    fmtUsd: fmtUsd,
    fmtCup: fmtCup,
    cleanVariant: cleanVariant,
    buildWaText: buildWaText,
    openWaClient: openWaClient,
    openWaSeller: openWaSeller,
    renderQr: renderQr,
    buildPngCanvas: buildPngCanvas,
    downloadPng: downloadPng
  };
})(window);
