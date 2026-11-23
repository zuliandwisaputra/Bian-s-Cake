/* Bian's Cake - motion.js
 * Animasi ringan untuk semua halaman (customer, akun, admin). Tanpa library.
 *  - animasi pembuka "kue dihias" sekali setelah pembeli masuk (includes/intro.php)
 *  - header berbayang saat halaman digulir
 *  - elemen muncul saat masuk layar (scroll reveal), bergiliran per baris lalu per kolom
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
    ".product", ".stat", ".best-hero", ".best-row",
    ".page-head", ".menu__head",
    ".pd__media", ".empty", ".message-card", ".pd__info > *", ".pd__spec",
    ".contact__card", ".contact__social", ".wa-card", ".shopfront",
    ".cart-list", ".cart-summary", ".co-summary", ".stepper", ".co-panel", ".pay-card", ".order-row",
    ".site-footer__grid > *", ".site-footer .piping--up",
    ".auth__inner > *"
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
      window.setTimeout(function () { countUp(el.querySelector(".stat__value")); }, delay + 200);
    }
  };

  /* Elemen yang masuk layar bersamaan diberi jeda: baris demi baris, lalu kiri ke kanan
     (kartu kue di satu baris muncul berurutan seperti gelombang yang tenang). */
  var showBatch = function (els) {
    var items = els.map(function (el) {
      var r = el.getBoundingClientRect();
      return { el: el, top: Math.round(r.top), left: r.left };
    }).sort(function (a, b) { return a.top - b.top || a.left - b.left; });
    var row = -1;
    var col = 0;
    var lastTop = null;
    items.forEach(function (it) {
      if (lastTop === null || Math.abs(it.top - lastTop) > 24) { row += 1; col = 0; lastTop = it.top; } else { col += 1; }
      show(it.el, Math.min(row * 120 + col * 80, 560));
    });
  };

  /* Tunggu foto di dalam elemen selesai dimuat (maks. 600 ms) agar tidak muncul kotak kosong
     lalu foto "nongol" di tengah animasi. */
  var whenImagesReady = function (els, done) {
    var pending = 0;
    var finished = false;
    var finish = function () { if (!finished) { finished = true; done(); } };
    els.forEach(function (el) {
      Array.prototype.forEach.call(el.querySelectorAll("img"), function (img) {
        if (img.complete) { return; }
        pending += 1;
        var one = function () { pending -= 1; if (pending === 0) { finish(); } };
        img.addEventListener("load", one, { once: true });
        img.addEventListener("error", one, { once: true });
      });
    });
    if (pending === 0) { finish(); } else { window.setTimeout(finish, 600); }
  };

  var startReveal = function () {
    if (!("IntersectionObserver" in window)) {
      Array.prototype.forEach.call(targets, function (el) { show(el, 0); });
      return;
    }
    var observer = new IntersectionObserver(function (entries) {
      var batch = [];
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) { return; }
        batch.push(entry.target);
        observer.unobserve(entry.target);
      });
      if (batch.length) { whenImagesReady(batch, function () { showBatch(batch); }); }
    }, { rootMargin: "0px 0px -6% 0px", threshold: 0.1 });

    Array.prototype.forEach.call(targets, function (el) { observer.observe(el); });
  };

  /* ---------- Animasi pembuka setelah masuk (sekali, bisa dilewati) ---------- */
  var intro = document.querySelector(".intro");
  if (intro) {
    var released = false;
    var release = function () {             // tirai mulai terangkat: halaman di bawahnya mulai beranimasi
      if (released) { return; }
      released = true;
      root.classList.remove("intro-playing");
      startReveal();
    };
    var removeIntro = function () {
      release();
      if (intro.parentNode) { intro.parentNode.removeChild(intro); }
      document.removeEventListener("keydown", onKey);
    };
    var skip = function () {
      if (intro.classList.contains("is-skipped")) { return; }
      intro.classList.add("is-skipped");
      release();
      window.setTimeout(removeIntro, 600);
    };
    var onKey = function (e) {
      if (e.key === "Escape") { skip(); }
    };
    intro.addEventListener("click", skip);
    document.addEventListener("keydown", onKey);
    intro.addEventListener("animationend", function (e) {
      if (e.target === intro) { removeIntro(); }
    });
    window.setTimeout(release, 1900);       // sama dengan jeda bc-intro-out di site.css
    window.setTimeout(removeIntro, 3400);   // pengaman
  } else {
    startReveal();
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
