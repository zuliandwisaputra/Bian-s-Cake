/* Bian's Cake - membuka popup pembayaran Midtrans Snap.
   Status pesanan TIDAK diubah dari browser; setelah popup ditutup halaman dimuat ulang
   dan server menanyakan status ke Midtrans. */
(function () {
  "use strict";
  var root = document.getElementById("pay-root");
  if (!root) { return; }
  var token = root.getAttribute("data-token");
  var clientKey = root.getAttribute("data-client-key");
  var snapUrl = root.getAttribute("data-snap-url");
  var btn = document.getElementById("pay-open");
  var msg = document.getElementById("pay-msg");
  if (!token || !clientKey || !snapUrl || !btn) { return; }

  var loaded = false;
  function say(t) { if (msg) { msg.textContent = t; } }
  function reload() { window.location.href = root.getAttribute("data-return") || window.location.href; }

  function load(cb) {
    if (loaded && window.snap) { cb(); return; }
    var s = document.createElement("script");
    s.src = snapUrl;
    s.setAttribute("data-client-key", clientKey);
    s.onload = function () { loaded = true; cb(); };
    s.onerror = function () { say("Gagal memuat halaman pembayaran. Periksa koneksi internet lalu coba lagi."); btn.disabled = false; };
    document.head.appendChild(s);
  }

  function open() {
    btn.disabled = true;
    say("");
    load(function () {
      window.snap.pay(token, {
        onSuccess: reload,
        onPending: reload,
        onError: function () { say("Pembayaran gagal. Silakan coba lagi."); btn.disabled = false; },
        onClose: function () { btn.disabled = false; }
      });
    });
  }

  btn.addEventListener("click", open);
  if (root.getAttribute("data-auto") === "1") { open(); }
})();
