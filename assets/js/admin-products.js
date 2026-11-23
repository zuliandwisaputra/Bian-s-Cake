/* Bian's Cake - skrip kecil untuk halaman Kelola Produk (admin) */
(function () {
  "use strict";

  // Konfirmasi sebelum aksi hapus (form dengan atribut data-confirm)
  document.addEventListener("submit", function (event) {
    var message =
      event.target.getAttribute && event.target.getAttribute("data-confirm");
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  // Pratinjau foto yang dipilih + pengecekan ukuran (server tetap memeriksa ulang)
  var form = document.querySelector("[data-product-form]");
  if (!form) {
    return;
  }

  var input = form.querySelector('input[type="file"]');
  var box = form.querySelector("[data-preview]");
  var img = form.querySelector("[data-preview-img]");
  if (!input || !box || !img) {
    return;
  }

  var originalSrc = img.getAttribute("src") || "";
  var maxBytes = parseInt(input.getAttribute("data-max-bytes"), 10) || 0;

  input.addEventListener("change", function () {
    var file = input.files && input.files[0];

    if (!file) {
      img.src = originalSrc;
      img.hidden = originalSrc === "";
      box.classList.toggle("is-empty", originalSrc === "");
      return;
    }

    if (maxBytes && file.size > maxBytes) {
      window.alert(
        "Ukuran foto melebihi batas " + Math.round(maxBytes / 1048576) + " MB. Pilih foto yang lebih kecil.",
      );
      input.value = "";
      img.src = originalSrc;
      img.hidden = originalSrc === "";
      box.classList.toggle("is-empty", originalSrc === "");
      return;
    }

    var reader = new FileReader();
    reader.onload = function (e) {
      img.src = e.target.result;
      img.hidden = false;
      box.classList.remove("is-empty");
    };
    reader.readAsDataURL(file);
  });
})();
