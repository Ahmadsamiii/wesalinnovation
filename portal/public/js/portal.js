(function () {
    'use strict';

    var ARABIC = '٠١٢٣٤٥٦٧٨٩';

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function latinDigits(value) {
        return value.replace(/[٠-٩]/g, function (c) { return ARABIC.indexOf(c); }).replace(/\D/g, '');
    }

    /* الرمز يُرسل وحده بعد آخر رقم. ومن ضغط الزر بعده لا يرسله مرة ثانية. */
    function autoSend(form) {
        form.addEventListener('submit', function (event) {
            if (form.querySelector('.busy')) { event.preventDefault(); }
        });
        // الرجوع إلى الصفحة يبدأ برمز فارغ.
        window.addEventListener('pageshow', function (event) { if (event.persisted) { form.reset(); } });

        return function () { if (!form.querySelector('.busy')) { form.requestSubmit(); } };
    }

    /* الرمز الاحتياطي في خانة واحدة. */
    function wholeCode(input) {
        var send = autoSend(input.form);
        input.addEventListener('input', function () {
            if (latinDigits(input.value).length === Number(input.dataset.length)) { send(); }
        });
    }

    /* خانات الرمز: تنتقل وحدها، وتقبل لصق الرمز كاملًا. */
    function codeBoxes(group) {
        var boxes = all('input', group);
        var send = autoSend(group.form);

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
                if (!digits) { return; }
                fill(index, digits);
                if (boxes.every(function (one) { return one.value; })) { send(); }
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
            var name = button.querySelector('span') || button;
            var label = name.textContent;
            button.hidden = false;
            button.addEventListener('click', function () {
                var done = function (text) {
                    name.textContent = text;
                    setTimeout(function () { name.textContent = label; }, 2500);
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
        document.addEventListener('submit', function (event) {
            // للصفحة رسالتها، ولشاشة المهلة رسالتها لأنها تغطي الصفحة.
            all('.offline').forEach(function (message) { message.hidden = navigator.onLine; });
            if (!navigator.onLine) { event.preventDefault(); }
        });
    }

    function sendPing(url) {
        var token = document.querySelector('meta[name="csrf-token"]').content;
        fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' } })
            .then(function (response) { if (response.status === 401 || response.status === 419) { location.reload(); } })
            .catch(function () {});
    }

    /* العد في شاشة المهلة: الرقم والحلقة، وتنبيه واحد لقارئ الشاشة في آخر 10 ثوانٍ. */
    function idleCount(dialog) {
        var warn = Number(dialog.dataset.warn) * 1000;
        var number = dialog.querySelector('[data-left]');
        var ring = dialog.querySelector('.idle-left');
        var status = dialog.querySelector('[data-soon]');

        return function (left) {
            var soon = left <= 10000;
            number.textContent = Math.ceil(left / 1000);
            ring.setAttribute('stroke-dashoffset', 100 - left / warn * 100);
            if (dialog.classList.contains('soon') === soon) { return; }
            dialog.classList.toggle('soon', soon);
            status.textContent = soon ? status.dataset.soon : '';
        };
    }

    /* شاشة مهلة قبل الخروج التلقائي. آخر نشاط مشترك بين التبويبات، والخادم هو الحكم. */
    function idleWatch(dialog) {
        var limit = Number(dialog.dataset.idle) * 1000;
        var warn = Number(dialog.dataset.warn) * 1000;
        var count = idleCount(dialog);
        var timer;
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

        function tick() {
            var idle = Date.now() - (Number(localStorage.getItem(KEY)) || 0);
            if (idle < limit - warn) { dialog.close(); return; }
            count(Math.max(0, limit - idle));
            // تُفتح حتى إن فات وقتها والتبويب مخفي: بها تعرف صفحة المسودة أن الخروج تلقائي فلا تسأل.
            if (!dialog.open) { dialog.showModal(); }
            // يُوقَف المؤقت قبل الإرسال: إرسال كل ثانية يلغي الانتقال السابق على خادم بطيء.
            if (idle >= limit) { clearInterval(timer); document.getElementById('expire').submit(); }
        }

        touch();
        ['pointerdown', 'keydown', 'scroll', 'pointermove'].forEach(function (name) {
            document.addEventListener(name, active, { passive: true });
        });
        dialog.querySelector('[data-stay]').addEventListener('click', stay);
        dialog.addEventListener('cancel', stay);

        document.addEventListener('submit', function (event) {
            if (event.target.id === 'idle-exit' && !event.defaultPrevented) { clearInterval(timer); }
        });
        window.addEventListener('pageshow', function (event) { if (event.persisted) { location.reload(); } });
        timer = setInterval(tick, 500);
    }

    /* الوقت الحي بتوقيت الرياض، بأرقام لاتينية. */
    function clock(node) {
        var locale = node.dataset.clock === 'ar' ? 'ar-SA-u-nu-latn-ca-gregory' : 'en-US';
        var format = new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true, timeZone: 'Asia/Riyadh' });
        var day = document.querySelector('[data-day]');
        var today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Riyadh' });

        setInterval(function () {
            // «1:20:08ص» بلا مسافة قبل ص وم، كما يكتبه الخادم.
            node.textContent = format.format(new Date()).replace(/\s(?=[صم]$)/, '');
            // يوم جديد في الرياض: تُطلب الصفحة من جديد ليتغير التاريخ.
            if (day && today.format(new Date()) > day.dataset.day) { location.reload(); }
        }, 1000);
    }

    /* قائمة الحساب تُغلق بزر الخروج من لوحة المفاتيح أو بالضغط خارجها. */
    function menu(details) {
        document.addEventListener('click', function (event) {
            if (!details.contains(event.target)) { details.open = false; }
        });
        details.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || !details.open) { return; }
            details.open = false;
            details.querySelector('summary').focus();
        });
    }

    /* الجرس يُحدَّث وحده كل دقيقة والصفحة ظاهرة، ويُعلن الجديد لقارئ الشاشة. */
    function bell(details) {
        var EVERY = 60000;
        var status = document.querySelector('[data-bell-status]');
        var last = Date.now();
        var stopped = false;
        var request;

        function unread() { return Number(details.querySelector('[data-unread]').dataset.unread); }

        function show(html) {
            var before = unread();
            // قائمة مفتوحة لا تتبدل تحت يد القارئ، والمؤشر يبقى مكانه.
            if (details.open || details.contains(document.activeElement)) { return; }
            details.innerHTML = html;
            // الاهتزاز للجديد وحده، لا مع كل تحديث.
            details.classList.toggle('rang', unread() > before);
            if (unread() <= before) { return; }
            status.textContent = details.querySelector('summary').getAttribute('aria-label');
        }

        function refresh() {
            if (stopped || document.hidden || !navigator.onLine || Date.now() - last < EVERY) { return; }
            last = Date.now();
            request = new AbortController();
            fetch(details.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: request.signal }).then(function (response) {
                // انتهت الجلسة: مؤقت الخمول يتولى الباقي. وما عداها عارض، يُعاد الطلب بعد دقيقة.
                if (response.status === 401 || response.redirected) { stopped = true; return; }
                if (!response.ok) { return; }
                return response.text().then(show);
            }).catch(function () {});
        }

        // لا طلب مع نموذج يُرسل، حتى لا تضيع رسالة الحفظ بينهما.
        document.addEventListener('submit', function () {
            last = Date.now();
            if (request) { request.abort(); }
        });
        document.addEventListener('visibilitychange', refresh);
        setInterval(refresh, 5000);
    }

    /* رسالة «تم» تختفي بعد ثماني ثوانٍ، والطويلة بعد وقت أطول، ولا تختفي والمؤشر أو التركيز عليها. */
    function toast(box) {
        var close = box.querySelector('[data-close]');
        var life = 8000 + Math.max(0, box.textContent.trim().length - 60) * 80;
        var timer;

        function hide() {
            // من أغلقها بلوحة المفاتيح يكمل من محتوى الصفحة، لا من أولها.
            if (box.contains(document.activeElement)) {
                var main = document.getElementById('main');
                main.tabIndex = -1;
                main.focus({ preventScroll: true });
            }
            box.classList.add('gone');
            setTimeout(function () { box.remove(); }, 260);
        }

        // بعد انتهاء الحدث، فيكون التركيز قد استقر في مكانه الجديد.
        function wait() {
            clearTimeout(timer);
            timer = setTimeout(function () {
                if (box.matches(':hover') || box.contains(document.activeElement)) { wait(); return; }
                hide();
            }, life);
        }

        function hold() { clearTimeout(timer); }

        close.hidden = false;
        close.addEventListener('click', hide);
        ['pointerenter', 'focusin'].forEach(function (name) { box.addEventListener(name, hold); });
        ['pointerleave', 'focusout'].forEach(function (name) { box.addEventListener(name, wait); });
        wait();
    }

    /* التبويب أو الخطوة الحالية تظهر في القائمة الأفقية من غير تمرير. */
    function showCurrent(list) {
        var item = list.querySelector('[aria-current]');
        if (!item || list.scrollWidth <= list.clientWidth) { return; }
        var box = item.getBoundingClientRect();
        var frame = list.getBoundingClientRect();
        list.scrollLeft += box.left + box.width / 2 - frame.left - frame.width / 2;
    }

    /* الزر الذي أُرسل به النموذج يظهر مشغولًا حتى تفتح الصفحة التالية. */
    function busyButtons() {
        document.addEventListener('submit', function (event) {
            var button = event.submitter || event.target.querySelector('button:not([type=button])');
            // بعد بقية المستمعين، فقد يوقف أحدهم الإرسال ليحفظ أولًا.
            setTimeout(function () {
                if (!button || event.defaultPrevented) { return; }
                button.classList.add('busy');
                button.setAttribute('aria-busy', 'true');
            });
        });
        // الرجوع إلى صفحة محفوظة يعيد الزر.
        window.addEventListener('pageshow', function () {
            all('.busy').forEach(function (button) {
                button.classList.remove('busy');
                button.removeAttribute('aria-busy');
            });
        });
    }

    /* شريط الإنجاز يمتد إلى قيمته مرة واحدة. */
    function growMeter(meter) {
        var value = meter.value;
        if (!value || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        meter.value = 0;
        meter.classList.add('grow');
        requestAnimationFrame(function () {
            requestAnimationFrame(function () { meter.value = value; });
        });
    }

    /* إعداد الحساب: الوضع المختار يظهر فورًا. */
    all('[data-theme-pick]').forEach(function (radio) {
        function show() { if (radio.checked) { document.documentElement.dataset.theme = radio.value; } }
        radio.addEventListener('change', show);
        show();
    });

    all('.me, .bell').forEach(menu);
    all('.bell').forEach(bell);
    all('.toast').forEach(toast);
    all('.track').forEach(showCurrent);
    all('.meter progress').forEach(growMeter);

    all('[data-clock]').forEach(clock);
    all('.six').forEach(codeBoxes);
    all('[data-length]').forEach(wholeCode);
    passwordFields();
    copyAndDownload();
    offlineGuard();
    busyButtons();
    all('.idle').forEach(idleWatch);
})();
