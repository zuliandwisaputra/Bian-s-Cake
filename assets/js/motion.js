/* Bian's Cake - motion.js
 * Animasi ringan untuk semua halaman (customer, akun, admin). Tanpa library.
 *  - header berbayang saat halaman digulir
 *  - elemen muncul bergantian saat masuk layar (scroll reveal)
 *  - angka di dashboard admin menghitung naik
 *  - taburan sprinkles saat pembayaran berhasil (sekali per pesanan)
 * Semua animasi dilewati bila pengguna memilih "kurangi gerakan" (prefers-reduced-motion).
 * Kelas "js-motion" dipasang oleh skrip kecil di <head> (lihat includes/header.php),
 * daftar elemen di REVEAL harus sama dengan daftar di assets/css/style.css.
 */
(function () {
  "use strict";

  var root = document.documentElement;
  var REVEAL = [
    ".page-head", ".menu__head", ".product", ".empty", ".message-card",
    ".pd__media", ".pd__info > *", ".pd__spec",
    ".contact__card", ".contact__social", ".wa-card",
    ".cart-list", ".cart-summary", ".co-summary", ".stepper", ".co-panel", ".pay-card", ".order-row",
    ".site-footer__grid > *", ".site-footer .piping--up",
    ".auth__inner > *",
    ".adm-head", ".stat", ".adm-card"
  ].join(",");

  /* ---------- Header berbayang saat digulir ---------- */
  var header = document.querySelector(".site-header");
  if (header) {
    var ticking = false;
    var onScroll = function () {
      if (ticking) { return; }
      ticking = true;
      window.requestAnimationFrame(function () {
        header.classList.toggle("is-scrolled", window.scrollY > 8);
        ticking = false;
      });
    };
    window.addEventListener("scroll", onScroll, { passive: true });
    onScroll();
  }

  if (!root.classList.contains("js-motion")) {
    return;   // pengguna memilih kurangi gerakan: tidak ada animasi
  }

  /* ---------- Angka dashboard menghitung naik ---------- */
  var formatNumber = function (n) {
    return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  };
  var countUp = function (el) {
    if (!el || el.getAttribute("data-counted")) { return; }
    el.setAttribute("data-counted", "1");
    var text = el.textContent.trim();
    var match = text.match(/^(\D*?)([\d.]+)$/);
    if (!match) { return; }
    var prefix = match[1];
    var target = parseInt(match[2].replace(/\./g, ""), 10);
    if (!target || target < 1) { return; }
    var duration = 900;
    var start = null;
    var step = function (now) {
      if (start === null) { start = now; }
      var t = Math.min(1, (now - start) / duration);
      var eased = 1 - Math.pow(1 - t, 3);
      el.textContent = prefix + formatNumber(Math.round(target * eased));
      if (t < 1) { window.requestAnimationFrame(step); } else { el.textContent = text; }
    };
    window.requestAnimationFrame(step);
  };

  /* ---------- Muncul saat masuk layar ---------- */
  var targets = document.querySelectorAll(REVEAL);
  var show = function (el, delay) {
    el.style.setProperty("--reveal-delay", delay + "ms");
    el.classList.add("is-visible");
    if (el.classList.contains("stat")) {
      window.setTimeout(function () { countUp(el.querySelector(".stat__value")); }, delay + 150);
    }
  };

  if (!("IntersectionObserver" in window)) {
    Array.prototype.forEach.call(targets, function (el) { show(el, 0); });
  } else {
    var observer = new IntersectionObserver(function (entries) {
      var batch = 0;
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        show(entry.target, Math.min(batch, 8) * 70);   // bergantian per baris yang masuk layar
        batch += 1;
        observer.unobserve(entry.target);
      });
    }, { rootMargin: "0px 0px -6% 0px", threshold: 0.08 });

    Array.prototype.forEach.call(targets, function (el) { observer.observe(el); });
  }

  /* ---------- Sprinkles saat pembayaran berhasil (sekali per pesanan per sesi) ---------- */
  var paid = document.querySelector(".pay-card.is-paid[data-order]");
  if (paid) {
    var key = "bc-sprinkles-" + paid.getAttribute("data-order");
    var seen = false;
    try { seen = window.sessionStorage.getItem(key) === "1"; window.sessionStorage.setItem(key, "1"); } catch (e) { seen = false; }
    if (!seen && typeof document.body.animate === "function") {
      var icon = paid.querySelector(".pay-card__icon") || paid;
      var box = icon.getBoundingClientRect();
      var originX = box.left + box.width / 2;
      var originY = box.top + box.height / 2;
      var layer = document.createElement("div");
      layer.className = "sprinkles";
      layer.setAttribute("aria-hidden", "true");
      document.body.appendChild(layer);
      var colors = ["#B0275C", "#F6CAD7", "#FFE8A3", "#2F7A4F", "#8E1D49", "#FFFFFF"];
      for (var i = 0; i < 44; i += 1) {
        var s = document.createElement("span");
        s.style.left = originX + "px";
        s.style.top = originY + "px";
        s.style.background = colors[i % colors.length];
        layer.appendChild(s);
        var angle = Math.random() * Math.PI * 2;
        var dist = 70 + Math.random() * 150;
        var dx = Math.cos(angle) * dist;
        var up = -60 - Math.random() * 120;
        var rot = (Math.random() * 720 - 360) + "deg";
        s.animate([
          { transform: "translate(-50%, -50%) rotate(0deg)", opacity: 1 },
          { transform: "translate(calc(-50% + " + dx * 0.7 + "px), calc(-50% + " + up + "px)) rotate(" + rot + ")", opacity: 1, offset: 0.35 },
          { transform: "translate(calc(-50% + " + dx + "px), calc(-50% + " + (up + 260 + Math.random() * 120) + "px)) rotate(" + rot + ")", opacity: 0 }
        ], { duration: 1500 + Math.random() * 900, easing: "cubic-bezier(.2,.6,.35,1)", fill: "forwards" });
      }
      window.setTimeout(function () { layer.remove(); }, 2700);
    }
  }
})();
