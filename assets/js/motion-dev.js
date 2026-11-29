/* Bian's Cake - motion-dev.js
 * Animasi berbasis PEGAS (spring) dengan Motion (motion.dev, lisensi MIT), versi ringkas di
 * assets/js/vendor/motion-lite.min.js (window.BCMotion: animate, inView, hover, press, scroll, stagger).
 *
 * Mengikuti skill .claude/skills/motion-dev-animations:
 *  - Purposeful : hanya untuk umpan balik interaksi dan menonjolkan best seller,
 *                 bukan menambah gerakan di mana-mana (animasi muncul-saat-digulir tetap di motion.js)
 *  - Performa   : hanya transform/opacity (dikerjakan kartu grafis)
 *  - Pegas      : stiffness 300-500, damping 13-26 (terasa alami, tidak kaku)
 *  - Aksesibel  : tidak berjalan bila pengguna memilih "kurangi gerakan" (prefers-reduced-motion);
 *                 efek hover/magnet hanya untuk mouse, sentuhan dan keyboard tetap normal
 *  - Aman       : bila library gagal dimuat, website tetap tampil dengan gaya CSS biasa
 *
 * Isi:
 *  1. Best seller : kartu "jatuh" lalu mengendap (polaroid), medali muncul memantul,
 *                   kartu terangkat saat disorot dan sedikit mengecil saat ditekan
 *  2. Kartu kue di daftar menu terangkat lembut saat disorot
 *  3. Semua tombol terasa "empuk" saat ditekan
 *  4. Tombol di bagian atas beranda sedikit mengikuti kursor (efek magnet)
 *  5. Foto kue di bagian atas beranda bergeser pelan saat halaman digulir (parallax)
 */
(function () {
  "use strict";

  var M = window.BCMotion;
  var root = document.documentElement;
  var media = function (q) { return !!(window.matchMedia && window.matchMedia(q).matches); };

  if (!M || !root.classList.contains("js-motion") || media("(prefers-reduced-motion: reduce)")) {
    return;
  }
  root.classList.add("mdv");   // CSS: transisi transform bawaan dimatikan agar tidak bentrok dengan pegas

  var mouse  = media("(hover: hover) and (pointer: fine)");
  var SPRING = { type: "spring", stiffness: 320, damping: 22 };   // umum: kartu
  var SNAPPY = { type: "spring", stiffness: 520, damping: 26 };   // cepat: tombol ditekan
  var BOUNCY = { type: "spring", stiffness: 380, damping: 13 };   // ceria: medali, kartu mendarat
  var withDelay = function (opts, delay) {
    var o = { delay: delay };
    Object.keys(opts).forEach(function (k) { o[k] = opts[k]; });
    return o;
  };
  var clamp = function (v, min, max) { return Math.max(min, Math.min(max, v)); };

  /* ---------- 1. Best seller ---------- */
  var best = document.querySelector(".best");
  if (best) {
    var polaroid = best.classList.contains("best--polaroid");

    Array.prototype.forEach.call(best.querySelectorAll(".best-item"), function (item) {
      var link  = item.querySelector(".best-item__link");
      var medal = item.querySelector(".best-item__medal");
      if (!link) { return; }
      var tilt = polaroid ? (parseFloat(getComputedStyle(item).getPropertyValue("--tilt")) || 0) : 0;
      if (polaroid) {
        M.animate(link, { rotate: tilt }, { duration: 0 });   // sama dengan kemiringan di CSS
      }

      // Masuk: dipicu saat motion.js menandai kartu .is-visible (jeda ikut urutan kartu)
      var enter = function () {
        var delay = (parseFloat(item.style.getPropertyValue("--reveal-delay")) || 0) / 1000;
        if (polaroid) {
          M.animate(link, { rotate: [tilt - 9, tilt], y: [-26, 0], scale: [1.05, 1] }, withDelay(BOUNCY, delay + 0.08));
        }
        if (medal && !item.classList.contains("best-item--first")) {   // medali #1 sudah berayun (CSS)
          M.animate(medal, { scale: [0.3, 1], rotate: [-28, 0] }, withDelay(BOUNCY, delay + 0.35));
        }
      };
      if (!item.classList.contains("is-visible")) {
        var watcher = new MutationObserver(function () {
          if (item.classList.contains("is-visible")) { watcher.disconnect(); enter(); }
        });
        watcher.observe(item, { attributes: true, attributeFilter: ["class"] });
      }

      // Disorot (mouse): terangkat; polaroid sekaligus menjadi lurus
      var rest  = polaroid ? { y: 0, rotate: tilt, scale: 1 } : { y: 0 };
      var raise = polaroid ? { y: -8, rotate: 0, scale: 1.02 } : { y: -6 };
      var hovering = false;
      if (mouse) {
        M.hover(link, function () {
          hovering = true;
          M.animate(link, raise, SPRING);
          return function () { hovering = false; M.animate(link, rest, SPRING); };
        });
      }
      // Ditekan: sedikit mengecil, lalu kembali
      M.press(link, function () {
        M.animate(link, { scale: 0.97 }, SNAPPY);
        return function () { M.animate(link, { scale: hovering ? (raise.scale || 1) : 1 }, SNAPPY); };
      });
    });
  }

  /* ---------- 2. Kartu kue di daftar menu ---------- */
  if (mouse) {
    M.hover(".product", function (card) {
      M.animate(card, { y: -6 }, SPRING);
      return function () { M.animate(card, { y: 0 }, SPRING); };
    });
  }

  /* ---------- 3. Tombol terasa empuk saat ditekan ---------- */
  M.press(".btn, .icon-btn", function (btn) {
    if (btn.disabled || btn.getAttribute("aria-disabled") === "true") { return; }
    M.animate(btn, { scale: 0.94 }, SNAPPY);
    return function () { M.animate(btn, { scale: 1 }, BOUNCY); };
  });

  /* ---------- 4. Tombol utama beranda: efek magnet halus (mouse saja) ---------- */
  if (mouse) {
    Array.prototype.forEach.call(document.querySelectorAll(".hero__cta .btn"), function (btn) {
      btn.addEventListener("pointermove", function (e) {
        var r = btn.getBoundingClientRect();
        M.animate(btn, {
          x: clamp((e.clientX - (r.left + r.width / 2)) * 0.2, -8, 8),
          y: clamp((e.clientY - (r.top + r.height / 2)) * 0.3, -5, 5)
        }, SPRING);
      });
      btn.addEventListener("pointerleave", function () {
        M.animate(btn, { x: 0, y: 0 }, BOUNCY);
      });
    });
  }

  /* ---------- 5. Parallax foto beranda (layar lebar saja) ---------- */
  var hero  = document.querySelector(".hero");
  var photo = hero && hero.querySelector(".hero__media img");
  if (photo && media("(min-width: 900px)")) {
    // foto bergeser lebih lambat dari latar pink di belakangnya: terasa berlapis
    M.scroll(M.animate(photo, { y: [0, 56] }, { ease: "linear" }), {
      target: hero,
      offset: ["start start", "end start"]
    });
  }
})();
