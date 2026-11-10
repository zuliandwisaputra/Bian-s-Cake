/*
 * Bian's Cake - admin-history.js
 * Halaman Histori Pemesanan: kirim filter otomatis saat tanggal dipilih.
 * Tanpa JavaScript, filter tetap bekerja lewat tombol cari (ikon kaca pembesar) atau Enter.
 */
(function () {
    'use strict';

    var form = document.querySelector('.hist-toolbar');
    if (!form) {
        return;
    }

    Array.prototype.forEach.call(form.querySelectorAll('input[type="date"]'), function (input) {
        input.addEventListener('change', function () {
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    });
}());
