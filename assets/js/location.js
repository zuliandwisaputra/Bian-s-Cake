/* Bian's Cake - hiasan peta lokasi toko (customer/contact.php)
 * Maskot "Kami di sini!" diletakkan di pusat peta, tepat di atas pin toko. Begitu peta
 * disentuh/digeser (fokus pindah ke iframe Google Maps), maskot disembunyikan agar tidak
 * salah posisi saat peta bergeser.
 */
(function () {
  "use strict";

  var frame = document.querySelector(".location__map iframe");
  var marker = document.querySelector(".location__marker");
  if (!frame || !marker) {
    return;
  }

  window.addEventListener("blur", function () {
    window.setTimeout(function () {
      if (document.activeElement === frame) {
        marker.classList.add("is-hidden");
      }
    }, 0);
  });
})();
