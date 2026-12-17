/* resenas-seguimiento-1612 · bloque de reseñas en /seguimiento/ (diseño aprobado 16-dic-2026 23:28). */
(function () {
  'use strict';
  var caja = document.querySelector('[data-cvdr]');
  if (!caja) return;
  var base = caja.getAttribute('data-cvdr-base') + caja.getAttribute('data-cvdr-pedido') + '/resena';
  var clave = caja.getAttribute('data-cvdr-clave');
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function pintar(grupo, n, animar) {
    var bs = grupo.querySelectorAll('.cvdr-estrella');
    for (var i = 0; i < bs.length; i++) {
      var on = i < n;
      bs[i].classList.toggle('is-on', on);
      bs[i].setAttribute('aria-checked', (i + 1) === n ? 'true' : 'false');
      if (animar && on && !reduce) {
        (function (b, k) { b.classList.remove('is-pop'); setTimeout(function () { b.classList.add('is-pop'); }, k * 120); })(bs[i], i);
      }
    }
  }

  function completo(form) {
    return ['estrellas_mensajero', 'estrellas_producto'].every(function (nombre) {
      var campo = form.querySelector('[name="' + nombre + '"]');
      return campo && campo.value;
    });
  }
  function revisar(form) {
    var boton = form.querySelector('button[type="submit"]');
    if (boton) boton.disabled = !completo(form);
  }

  function preparar(form) {
    form.querySelectorAll('[data-cvdr-estrellas]').forEach(function (grupo) {
      var campo = form.querySelector('input[name="' + grupo.getAttribute('data-cvdr-estrellas') + '"]');
      grupo.addEventListener('click', function (e) {
        var b = e.target.closest('.cvdr-estrella'); if (!b) return;
        var n = Number(b.getAttribute('data-valor'));
        campo.value = String(n);
        pintar(grupo, n, true);
        revisar(grupo.closest('form'));
      });
      grupo.addEventListener('keydown', function (e) {
        var n = Number(campo.value || 0);
        if (e.key === 'ArrowRight' || e.key === 'ArrowUp') n = Math.min(5, n + 1);
        else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') n = Math.max(1, n - 1);
        else return;
        e.preventDefault(); campo.value = String(n); pintar(grupo, n, false); revisar(grupo.closest('form'));
      });
    });
    var ta = form.querySelector('textarea');
    if (ta) ta.addEventListener('input', function () { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 96) + 'px'; });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var estado = form.querySelector('[data-cvdr-estado]');
      // El botón está desactivado hasta tener las dos notas; si aun así llega, no se envía y no se avisa.
      if (!completo(form)) return;
      var boton = form.querySelector('button[type="submit"]');
      boton.disabled = true;
      estado.textContent = '';
      var cuerpo = {
        key: clave,
        estrellas_mensajero: Number(form.querySelector('[name="estrellas_mensajero"]').value),
        estrellas_producto: Number(form.querySelector('[name="estrellas_producto"]').value),
        comentario_producto: ta ? ta.value : '',
        permiso_publicar: form.querySelector('[name="permiso_publicar"]').checked ? 'si' : 'no'
      };
      fetch(base, { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(cuerpo) })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d, status: r.status }; }); })
        .then(function (x) {
          if (!x.ok && x.status !== 409) throw new Error(x.d && x.d.message ? x.d.message : 'No se pudo enviar.');
          if (x.d && x.d.html) return mostrar(x.d.html);
          return fetch(base + '?key=' + encodeURIComponent(clave), { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function () { window.location.reload(); });
        })
        .catch(function (err) { boton.disabled = false; estado.textContent = err.message; });
    });
  }

  function mostrar(html) {
    var actual = caja.firstElementChild;
    var poner = function () {
      caja.innerHTML = html;
      var nuevo = caja.firstElementChild;
      if (nuevo && !reduce) nuevo.classList.add('cvdr-entra');
      caja.scrollIntoView({ block: 'start', behavior: reduce ? 'auto' : 'smooth' });
    };
    if (actual && !reduce) { actual.classList.add('cvdr-sale'); setTimeout(poner, 200); } else poner();
  }

  caja.addEventListener('click', function (e) {
    var tp = e.target.closest('[data-cvdr-trustpilot]');
    if (!tp) return;
    try {
      var url = base + '/trustpilot';
      var datos = JSON.stringify({ key: clave });
      if (navigator.sendBeacon) navigator.sendBeacon(url, new Blob([datos], { type: 'application/json' }));
      else fetch(url, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: datos });
    } catch (ignore) {}
  });

  var form = caja.querySelector('[data-cvdr-form]');
  if (form) { preparar(form); revisar(form); }
})();
