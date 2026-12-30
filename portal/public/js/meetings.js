/* شاشة المواعيد: يظهر اليوم المختار في شريط الأيام بعد فتح الصفحة. الصفحة تعمل كاملة بلا هذا الملف. */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var strip = document.querySelector('.mt-strip');
        var day = strip && strip.querySelector('[aria-current]');

        if (day) {
            strip.scrollLeft += day.getBoundingClientRect().left - strip.getBoundingClientRect().left - (strip.clientWidth - day.offsetWidth) / 2;
        }
    });
}());
