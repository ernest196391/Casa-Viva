/* 3.13.84 — Ficha de producto en el teléfono (auditoría de cliente, 13-oct). Solo presentación: no toca precios, stock ni pedidos. */
(function ($) {
  "use strict";
  var form = document.querySelector("form.variations_form");
  if (!form) return;
  var select = form.querySelector("table.variations select");

  // 1) Colores y tallas con nombre legible: «azul-claro» → «Azul claro» (solo el texto; el valor no cambia).
  function prettify() {
    form.querySelectorAll("table.variations select option").forEach(function (option) {
      var text = option.textContent.trim();
      if (!option.value || text !== option.value || !/^[a-záéíóúñü][a-z0-9áéíóúñü]*(-[a-z0-9áéíóúñü]+)*$/.test(text)) return;
      var nice = text.replace(/-/g, " ");
      option.textContent = nice.charAt(0).toUpperCase() + nice.slice(1);
    });
  }
  prettify();
  if ($) $(form).on("woocommerce_update_variation_values", prettify);

  // 2) Saber si ya eligió color/talla.
  function chosen() {
    var id = form.querySelector("input[name=variation_id]");
    return !!(id && Number(id.value) > 0);
  }
  function hint() {
    form.scrollIntoView({ behavior: "smooth", block: "center" });
    form.classList.add("cvd-pick-hint");
    window.setTimeout(function () { form.classList.remove("cvd-pick-hint"); }, 1800);
    if (select) window.setTimeout(function () { select.focus({ preventScroll: true }); }, 450);
  }

  // 3) «Comprar ahora» sin color elegido recargaba la página con un error rojo: ahora lleva a elegir.
  form.addEventListener("click", function (event) {
    if (!event.target.closest(".cvm-buy-now") || chosen()) return;
    event.preventDefault();
    hint();
  }, true);

  // 4) Barra fija de compra: dice «Elegir color» hasta que se elige; tocarla sin elegir lleva al selector.
  var bar = document.querySelector("[data-cvd-buybar]");
  var go = bar && bar.querySelector("[data-cvd-buybar-go]");
  if (bar && go) {
    var what = select ? select.name.replace(/^attribute_(pa_)?/, "").replace(/[-_]+/g, " ").toLowerCase() : "";
    var word = /^(color|talla|tamaño|tamano|medida|modelo)$/.test(what) ? what.replace("tamano", "tamaño") : "opción";
    var ready = document.querySelector(".cvm-buy-now") ? "Comprar ahora" : "Añadir al carrito";
    var label = function () { go.textContent = chosen() ? ready : "Elegir " + word; };
    // En captura sobre la barra: llega antes que el botón de «Comprar ahora» del plugin de marca.
    bar.addEventListener("click", function (event) {
      if (!event.target.closest("[data-cvd-buybar-go]") || chosen()) return;
      event.preventDefault();
      event.stopPropagation();
      hint();
    }, true);
    if ($) $(form).on("found_variation reset_data hide_variation show_variation", function () { window.setTimeout(label, 0); });
    label();
    window.addEventListener("load", label);
  }

  // 6) 3.14.74 (Lennys 28-oct: cortinas con alfombra en estampados parecidos): al elegir un diseño sale junto al botón
  //    «Elegiste: Verde» con SU foto (sin foto propia, la del producto) y la foto grande pasa a ese diseño.
  //    Tocar el recuadro sube a la foto grande. Solo presentación: no toca precio, stock ni pedido.
  if ($) {
    var gallery = document.querySelector("div.product .woocommerce-product-gallery") || document.querySelector("div.product .images");
    var mainImg = function () { return gallery && (gallery.querySelector(".woocommerce-product-gallery__image img") || gallery.querySelector("img")); };
    var file = function (url) { return String(url || "").split("?")[0].split("/").pop().replace(/(\.(webp|jpe?g|png|gif|avif))+$/i, "").replace(/-\d+x\d+$/, "").replace(/-scaled$/, ""); };
    var box = document.createElement("div");
    box.className = "cvd-chosen";
    box.hidden = true;
    box.setAttribute("role", "status");
    box.setAttribute("aria-live", "polite");
    box.innerHTML = '<img class="cvd-chosen__img" alt="" width="64" height="64" decoding="async"><span class="cvd-chosen__text"><small>Elegiste</small><b></b><em>Mira la foto antes de comprar</em></span>';
    var wrap = form.querySelector(".single_variation_wrap");
    if (wrap) wrap.insertBefore(box, wrap.firstChild); else form.appendChild(box);
    var chosenName = function () {
      var parts = [];
      form.querySelectorAll("table.variations select").forEach(function (one) {
        var option = one.options[one.selectedIndex];
        if (one.value && option) parts.push(option.textContent.trim());
      });
      return parts.join(" · ");
    };
    var saved = null;
    var savedThumb = null;
    var currentVariation = null;
    var mainImg = function () {
      // Siempre la foto de la PRIMERA diapositiva (la grande al inicio), no la que esté visible tras deslizar.
      return gallery && (gallery.querySelector(".woocommerce-product-gallery__wrapper > .woocommerce-product-gallery__image img") || gallery.querySelector("img"));
    };
    var firstThumb = function () { return gallery && gallery.querySelector(".flex-control-nav li:first-child img, .flex-control-thumbs li:first-child img"); };
    var wrapperShift = function () {
      var w = gallery && gallery.querySelector(".woocommerce-product-gallery__wrapper");
      if (!w) return 0;
      var t = window.getComputedStyle(w).transform;
      if (!t || t === "none") return 0;
      var nums = t.slice(t.indexOf("(") + 1, -1).split(",");
      return Math.abs(parseFloat(nums.length === 16 ? nums[12] : nums[4]) || 0);
    };
    var sliderToStart = function () {
      if (!$ || !gallery || !$.fn || typeof $.fn.flexslider !== "function") return;
      var $g = $(gallery);
      var slider = $g.data("flexslider");
      if (!slider || !slider.vars) return;
      if (slider.currentSlide === 0 && wrapperShift() < 2) return;
      var speed = slider.vars.animationSpeed;
      slider.vars.animationSpeed = 0;
      try { $g.flexslider(0); } catch (e) {}
      slider.vars.animationSpeed = speed;
    };
    var restoreAttrs = function (el, bag) {
      if (!el || !bag) return;
      Object.keys(bag).forEach(function (attr) { if (bag[attr] === null) el.removeAttribute(attr); else el.setAttribute(attr, bag[attr]); });
    };
    var restore = function () {
      restoreAttrs(mainImg(), saved);
      saved = null;
      restoreAttrs(firstThumb(), savedThumb);
      savedThumb = null;
      sliderToStart();
    };
    // 25-dic: si la foto de la variación ya está en la galería (p. ej. Blanco en #118), WooCommerce NO cambia la
    // foto grande: desliza el carrusel hasta esa foto (1–3 s pasando por otras fotos, y en blanco si es perezosa).
    // Aquí la foto de la variación se pone directamente en la primera diapositiva y el carrusel vuelve al inicio
    // sin animación, así el cambio es inmediato. Solo presentación: no toca precio, stock ni pedido.
    var putMain = function (image) {
      var img = mainImg();
      if (!img || !image || !image.src) return;
      if (!saved) {
        saved = {};
        ["src", "srcset", "sizes", "data-src", "data-srcset", "data-large_image", "data-large_image_width", "data-large_image_height", "alt", "title", "width", "height", "loading"].forEach(function (attr) { saved[attr] = img.getAttribute(attr); });
      }
      var want = file(image.full_src || image.src);
      var have = [img.currentSrc, img.getAttribute("src"), img.getAttribute("data-large_image")].map(file);
      if (have.indexOf(want) === -1 && have.indexOf(file(image.src)) === -1) {
        img.setAttribute("src", image.src);
        if (image.srcset) img.setAttribute("srcset", image.srcset); else img.removeAttribute("srcset");
        if (image.sizes) img.setAttribute("sizes", image.sizes);
        img.removeAttribute("data-src");
        img.removeAttribute("data-srcset");
        if (image.full_src) img.setAttribute("data-large_image", image.full_src);
        if (image.full_src_w) img.setAttribute("data-large_image_width", image.full_src_w);
        if (image.full_src_h) img.setAttribute("data-large_image_height", image.full_src_h);
        if (image.alt) img.setAttribute("alt", image.alt);
        img.setAttribute("loading", "eager");
        var link = img.closest("a");
        if (link && image.full_src) link.setAttribute("href", image.full_src);
        var slide = img.closest(".woocommerce-product-gallery__image");
        var zoom = slide && slide.querySelector("img.zoomImg");
        if (zoom && image.full_src) zoom.setAttribute("src", image.full_src);
      }
      var th = firstThumb();
      var thumbSrc = image.gallery_thumbnail_src || image.thumb_src;
      if (th && thumbSrc && file(th.getAttribute("src")) !== file(thumbSrc)) {
        if (!savedThumb) {
          savedThumb = {};
          ["src", "srcset", "sizes", "alt"].forEach(function (attr) { savedThumb[attr] = th.getAttribute(attr); });
        }
        th.setAttribute("src", thumbSrc);
        th.removeAttribute("srcset");
        th.removeAttribute("sizes");
      }
    };
    var ensureMain = function (image) {
      if (!gallery || !image || !image.src) return;
      sliderToStart();
      putMain(image);
    };
    var settle = function (image) {
      [0, 40, 120, 260, 450, 700, 1000].forEach(function (ms) {
        window.setTimeout(function () {
          if (!currentVariation || currentVariation.image !== image) return;
          ensureMain(image);
        }, ms);
      });
    };
    $(form).on("found_variation", function (event, variation) {
      var name = chosenName();
      var image = variation && variation.image ? variation.image : null;
      var thumb = image && (image.gallery_thumbnail_src || image.thumb_src || image.src);
      if (!name) { box.hidden = true; return; }
      box.querySelector("b").textContent = name;
      var pic = box.querySelector("img");
      if (thumb) { pic.src = thumb; pic.alt = name; pic.hidden = false; } else { pic.hidden = true; }
      box.hidden = false;
      currentVariation = variation;
      if (image && image.src) settle(image);
    });
    $(form).on("reset_data hide_variation", function () { box.hidden = true; currentVariation = null; restore(); window.setTimeout(function () { if (!currentVariation) restore(); }, 80); });
    box.addEventListener("click", function () {
      if (gallery) gallery.scrollIntoView({ behavior: "smooth", block: "start" });
    });
  }

  // 5) Si solo queda una opción (las agotadas ya no salen en la lista), se elige sola.
  if ($) {
    $(function () {
      window.setTimeout(function () {
        form.querySelectorAll("table.variations select").forEach(function (one) {
          if (one.value) return;
          var real = Array.prototype.filter.call(one.options, function (option) { return option.value && !option.disabled; });
          if (real.length === 1) { one.value = real[0].value; $(one).trigger("change"); }
        });
      }, 0);
    });
  }
})(window.jQuery);
