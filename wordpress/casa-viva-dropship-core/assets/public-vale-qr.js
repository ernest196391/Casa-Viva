(function () {
  "use strict";
  var trigger = document.querySelector("[data-vale-qr-open]");
  var overlay = document.getElementById("cvd-vale-qr-overlay");
  if (!trigger || !overlay) return;
  var payload = String(trigger.getAttribute("data-vale-qr") || "");
  var small = trigger.querySelector("[data-vale-qr-canvas]");
  var large = overlay.querySelector("[data-vale-qr-large]");
  var closeButtons = overlay.querySelectorAll("[data-vale-qr-close]");
  var lastFocus = null;

  function paint(target) {
    if (!target || !payload || !window.CVQRCode || typeof window.CVQRCode.toString !== "function") return;
    window.CVQRCode.toString(payload, {
      type: "svg",
      margin: 2,
      errorCorrectionLevel: "M",
      color: { dark: "#000000", light: "#FFFFFF" }
    }, function (err, svg) {
      if (err || !svg) return;
      target.innerHTML = svg;
    });
  }

  function openOverlay() {
    lastFocus = document.activeElement;
    overlay.hidden = false;
    document.body.classList.add("qr-open");
    trigger.setAttribute("aria-expanded", "true");
    var close = overlay.querySelector(".qr-close");
    if (close) close.focus();
  }

  function closeOverlay() {
    overlay.hidden = true;
    document.body.classList.remove("qr-open");
    trigger.setAttribute("aria-expanded", "false");
    if (lastFocus && typeof lastFocus.focus === "function") lastFocus.focus();
    else trigger.focus();
  }

  paint(small);
  paint(large);
  trigger.setAttribute("aria-expanded", "false");
  trigger.addEventListener("click", openOverlay);
  overlay.addEventListener("click", function (event) {
    if (event.target === overlay) closeOverlay();
  });
  Array.prototype.forEach.call(closeButtons, function (button) {
    button.addEventListener("click", closeOverlay);
  });
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && !overlay.hidden) closeOverlay();
  });
})();
