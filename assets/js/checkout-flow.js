/* Bian's Cake - skrip kecil langkah checkout. Validasi sebenarnya tetap di server. */
(function () {
  "use strict";
  document.documentElement.classList.add("js");

  // Tampilkan blok sesuai pilihan "Diantar" / "Ambil Sendiri"
  var form = document.getElementById("co-delivery-form");
  if (form) {
    var update = function () {
      var checked = form.querySelector('input[name="method"]:checked');
      var method = checked ? checked.value : "";
      var blocks = document.querySelectorAll("[data-show-for]");
      for (var i = 0; i < blocks.length; i++) {
        blocks[i].classList.toggle("is-on", blocks[i].getAttribute("data-show-for") === method);
      }
    };
    form.addEventListener("change", update);
    update();
  }

  // Cegah klik ganda pada tombol bayar (satu klik = satu pesanan)
  document.addEventListener("submit", function (event) {
    var f = event.target;
    if (!f.hasAttribute || !f.hasAttribute("data-once")) { return; }
    if (f.getAttribute("data-submitted") === "1") { event.preventDefault(); return; }
    f.setAttribute("data-submitted", "1");
    var btn = f.querySelector('button[type="submit"]');
    if (btn) { btn.classList.add("is-busy"); btn.textContent = "Memproses..."; }
  });
})();
