/* العد التنازلي لمهلة الرد. القيم الأولى من الخادم، وبعد نهاية اليوم تُطلب الصفحة من جديد ليتغير نصها. */
(function () {
    'use strict';

    var DAY = 86400000;
    var RIYADH = 3 * 3600000;

    function parts(left) {
        var seconds = Math.floor(left / 1000);
        return { days: Math.floor(seconds / 86400), hours: Math.floor(seconds / 3600) % 24, minutes: Math.floor(seconds / 60) % 60, seconds: seconds % 60 };
    }

    /* الحركة لما يتغير نادرًا. الثواني تتبدل بلا حركة. */
    function write(cell, value) {
        var unit = cell.dataset.unit;
        var text = unit === 'days' ? String(value) : String(value).padStart(2, '0');
        var number = cell.querySelector('b');
        if (number.textContent === text) { return; }
        number.textContent = text;
        if (unit === 'seconds') { return; }
        number.classList.remove('turn');
        void number.offsetWidth;
        number.classList.add('turn');
    }

    /* لا تُحدَّث الصفحة وفيها ملاحظة لم تُرسل. */
    function idle() {
        return !document.hidden && navigator.onLine && !document.querySelector('.busy, dialog[open]')
            && Array.prototype.every.call(document.querySelectorAll('textarea'), function (field) {
                return field.value === field.defaultValue && field !== document.activeElement;
            });
    }

    function run(box) {
        // ساعة الخادم هي المرجع، فقد تكون ساعة الجهاز غير مضبوطة.
        var shift = Number(box.dataset.now) - Date.now();
        var ends = Number(box.dataset.ends);
        var cells = box.querySelectorAll('[data-unit]');
        var today = box.querySelector('[data-today]');
        // منتصف الليل بتوقيت الرياض، وبعده بثانيتين حتى يسبقنا الخادم إليه.
        var tomorrow = (Math.floor((Number(box.dataset.now) + RIYADH) / DAY) + 1) * DAY - RIYADH + 2000;

        function tick() {
            var now = Date.now() + shift;
            var values = parts(Math.max(0, ends - now));
            cells.forEach(function (cell) { write(cell, values[cell.dataset.unit]); });
            if (today) { today.value = now >= tomorrow ? 100 : ((now + RIYADH) % DAY) / DAY * 100; }
            if (now >= tomorrow && idle()) { clearInterval(timer); location.reload(); }
        }

        var timer = setInterval(tick, 1000);
        tick();
    }

    document.querySelectorAll('.countdown[data-ends]').forEach(run);
})();
