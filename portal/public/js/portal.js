(function () {
    'use strict';

    var ARABIC = '٠١٢٣٤٥٦٧٨٩';

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function latinDigits(value) {
        return value.replace(/[٠-٩]/g, function (c) { return ARABIC.indexOf(c); }).replace(/\D/g, '');
    }

    /* خانات الرمز: تنتقل وحدها، وتقبل لصق الرمز كاملًا. */
    function codeBoxes(group) {
        var boxes = all('input', group);

        function fill(from, text) {
            var start = text.length >= boxes.length ? 0 : from;
            text.split('').slice(0, boxes.length - start).forEach(function (digit, i) {
                boxes[start + i].value = digit;
            });
            boxes[Math.min(start + text.length, boxes.length - 1)].focus();
        }

        boxes.forEach(function (box, index) {
            box.addEventListener('input', function () {
                var digits = latinDigits(box.value);
                box.value = '';
                if (digits) { fill(index, digits); }
            });
            box.addEventListener('keydown', function (event) {
                if (event.key === 'Backspace' && !box.value && index) {
                    event.preventDefault();
                    boxes[index - 1].value = '';
                    boxes[index - 1].focus();
                }
            });
            box.addEventListener('focus', function () { box.select(); });
        });
    }

    function passwordFields() {
        all('[data-reveal]').forEach(function (button) {
            var input = document.getElementById(button.dataset.reveal);
            button.hidden = false;
            button.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-pressed', String(show));
            });
        });

        var first = document.getElementById('password');
        var second = document.getElementById('password_confirmation');
        if (!first || !second) { return; }

        function mark(rule, met) {
            var item = document.querySelector('[data-rule="' + rule + '"]');
            item.classList.toggle('met', met);
            item.querySelector('.vh').hidden = !met;
        }

        function check() {
            var min = Number(document.querySelector('[data-rule="length"]').dataset.min);
            mark('length', Array.from(first.value).length >= min);
            mark('match', first.value !== '' && first.value === second.value);
        }

        first.addEventListener('input', check);
        second.addEventListener('input', check);
    }

    function textOf(id) {
        var element = document.getElementById(id);
        var items = all('li', element);

        return (items.length ? items : [element]).map(function (node) { return node.textContent.trim(); }).join('\n');
    }

    function copyAndDownload() {
        all('[data-copy]').forEach(function (button) {
            var label = button.textContent;
            button.hidden = false;
            button.addEventListener('click', function () {
                var done = function (text) {
                    button.textContent = text;
                    setTimeout(function () { button.textContent = label; }, 2500);
                };
                if (!navigator.clipboard) { return done(button.dataset.failed); }
                navigator.clipboard.writeText(textOf(button.dataset.copy)).then(
                    function () { done(button.dataset.done); },
                    function () { done(button.dataset.failed); }
                );
            });
        });

        all('[data-download]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () {
                var link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([textOf(button.dataset.download)], { type: 'text/plain' }));
                link.download = 'wesal-backup-codes.txt';
                link.click();
                URL.revokeObjectURL(link.href);
            });
        });
    }

    function offlineGuard() {
        var message = document.querySelector('.offline');
        document.addEventListener('submit', function (event) {
            if (navigator.onLine) { message.hidden = true; return; }
            event.preventDefault();
            message.hidden = false;
        });
    }

    function sendPing(url) {
        var token = document.querySelector('meta[name="csrf-token"]').content;
        fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } })
            .then(function (response) { if (response.status === 401 || response.status === 419) { location.reload(); } })
            .catch(function () {});
    }

    /* تنبيه قبل الخروج التلقائي بدقيقة. آخر نشاط مشترك بين التبويبات، والخادم هو الحكم. */
    function idleWatch(dialog) {
        var limit = Number(dialog.dataset.idle) * 1000;
        var lastPing = Date.now();
        var KEY = 'portal.activity';

        function touch() { localStorage.setItem(KEY, String(Date.now())); }

        function ping() {
            lastPing = Date.now();
            sendPing(dialog.dataset.ping);
        }

        function active() {
            if (dialog.open) { return; }
            touch();
            if (Date.now() - lastPing > 30000) { ping(); }
        }

        function stay() {
            dialog.close();
            touch();
            ping();
        }

        touch();
        ['pointerdown', 'keydown', 'scroll', 'pointermove'].forEach(function (name) {
            document.addEventListener(name, active, { passive: true });
        });
        dialog.querySelector('[data-stay]').addEventListener('click', stay);
        dialog.addEventListener('cancel', stay);

        // يُوقَف المؤقت قبل الإرسال: إرسال كل ثانية يلغي الانتقال السابق على خادم بطيء.
        var timer = setInterval(function () {
            var idle = Date.now() - (Number(localStorage.getItem(KEY)) || 0);
            if (idle >= limit) { clearInterval(timer); document.getElementById('expire').submit(); return; }
            if (idle >= limit - 60000 && !dialog.open) { dialog.showModal(); }
            if (idle < limit - 60000 && dialog.open) { dialog.close(); }
        }, 1000);
    }

    all('.six').forEach(codeBoxes);
    passwordFields();
    copyAndDownload();
    offlineGuard();
    all('.idle').forEach(idleWatch);
})();
