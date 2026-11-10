/* Bian's Cake - skrip kecil halaman keranjang */
(function () {
  "use strict";

  // Konfirmasi sebelum aksi berisiko (form dengan atribut data-confirm), mis. "Hapus Semua".
  // Validasi dan aksi sebenarnya tetap dilakukan server.
  document.addEventListener("submit", function (event) {
    var message =
      event.target.getAttribute && event.target.getAttribute("data-confirm");
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });
})();
