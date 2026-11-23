/* Bian's Cake - skrip kecil halaman keranjang
 *  - konfirmasi sebelum aksi berisiko (form dengan atribut data-confirm), mis. "Kosongkan"
 *  - kotak centang (data-autosubmit) langsung dikirim saat diubah
 *  - centang, tambah/kurang jumlah, dan hapus dikirim tanpa memuat ulang halaman:
 *    halaman keranjang terbaru diambil dari server, lalu isi daftar & ringkasan diganti.
 * Semua validasi tetap di server (customer/cart_update.php). Tanpa JavaScript, form tetap
 * bekerja seperti biasa (halaman dimuat ulang).
 */
(function () {
  "use strict";

  var layout = document.querySelector(".cart-layout");
  var busy = false;

  // Konfirmasi dulu untuk form ber-data-confirm.
  document.addEventListener("submit", function (event) {
    var message =
      event.target.getAttribute && event.target.getAttribute("data-confirm");
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  // Kotak centang: kirim form-nya begitu diubah.
  document.addEventListener("change", function (event) {
    var box = event.target;
    if (!box.matches || !box.matches("input[data-autosubmit]") || !box.form) {
      return;
    }
    if (typeof box.form.requestSubmit === "function") {
      box.form.requestSubmit();
    } else {
      box.form.submit();
    }
  });

  if (!layout || !window.fetch || !window.DOMParser || !window.FormData) {
    return;
  }

  // Ganti isi elemen lama dengan versi terbaru dari halaman hasil server.
  var swapInner = function (doc, selector) {
    var now = document.querySelector(selector);
    var next = doc.querySelector(selector);
    if (now && next) {
      now.innerHTML = next.innerHTML;
    }
  };

  var applyPage = function (html) {
    var doc = new DOMParser().parseFromString(html, "text/html");
    if (!doc.querySelector(".cart-list") || !doc.querySelector(".cart-summary")) {
      return false; // tampilan berubah (mis. keranjang jadi kosong): muat halaman penuh
    }

    swapInner(doc, ".cart-list");
    swapInner(doc, ".cart-summary");
    swapInner(doc, ".page-head");

    // Pesan (flash) di atas daftar
    Array.prototype.forEach.call(document.querySelectorAll(".page-flash"), function (el) {
      el.remove();
    });
    Array.prototype.forEach.call(doc.querySelectorAll(".page-flash"), function (el) {
      layout.parentNode.insertBefore(document.importNode(el, true), layout);
    });

    // Angka keranjang di navbar
    var navNow = document.querySelector('.nav__icon[href$="/customer/cart.php"]');
    var navNext = doc.querySelector('.nav__icon[href$="/customer/cart.php"]');
    if (navNow && navNext) {
      navNow.replaceWith(document.importNode(navNext, true));
    }
    swapInner(doc, ".user-menu__list"); // angka keranjang di menu akun
    return true;
  };

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (
      event.defaultPrevented ||
      !layout.contains(form) ||
      form.hasAttribute("data-confirm") ||
      !/cart_update\.php$/.test(form.getAttribute("action") || "")
    ) {
      return;
    }
    event.preventDefault();
    if (busy) {
      return;
    }

    var data = new FormData(form);
    var submitter = event.submitter;
    if (submitter && submitter.name) {
      data.append(submitter.name, submitter.value);
    }
    var focusId = document.activeElement && document.activeElement.id;

    busy = true;
    layout.setAttribute("aria-busy", "true");

    // Server menjawab dengan redirect ke cart.php; fetch mengikutinya dan memberi HTML-nya.
    // Jika gagal, buka halaman keranjang biasa (GET) agar tampilan sesuai isi sebenarnya.
    // getAttribute: form ini punya kolom bernama "action", jadi form.action bukan URL-nya.
    var url = new URL(form.getAttribute("action"), window.location.href).href;
    fetch(url, { method: "POST", body: data, credentials: "same-origin" })
      .then(function (res) {
        if (!res.ok) {
          throw new Error("HTTP " + res.status);
        }
        return res.text().then(function (html) {
          if (!applyPage(html)) {
            window.location.assign(res.url || "cart.php");
            return;
          }
          var again = focusId && document.getElementById(focusId);
          if (again && !again.disabled) {
            again.focus();
          }
        });
      })
      .catch(function () {
        window.location.assign("cart.php");
      })
      .then(function () {
        busy = false;
        layout.removeAttribute("aria-busy");
      });
  });
})();
