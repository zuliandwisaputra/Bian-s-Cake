/* Bian's Cake - menu akun di navbar (includes/navbar.php)
 * Menu memakai <details>, jadi tetap bisa dibuka tanpa JavaScript. Skrip ini hanya
 * menutupnya saat klik di luar menu, saat fokus keyboard pindah keluar, atau saat menekan Esc.
 */
(function () {
  "use strict";

  var menus = document.querySelectorAll("details.user-menu");
  if (!menus.length) {
    return;
  }
  var each = function (fn) {
    Array.prototype.forEach.call(menus, fn);
  };

  document.addEventListener("click", function (event) {
    each(function (menu) {
      if (menu.open && !menu.contains(event.target)) {
        menu.open = false;
      }
    });
  });

  document.addEventListener("keydown", function (event) {
    if (event.key !== "Escape") {
      return;
    }
    each(function (menu) {
      if (menu.open) {
        menu.open = false;
        menu.querySelector("summary").focus();
      }
    });
  });

  each(function (menu) {
    menu.addEventListener("focusout", function (event) {
      if (menu.open && event.relatedTarget && !menu.contains(event.relatedTarget)) {
        menu.open = false;
      }
    });
  });
})();
