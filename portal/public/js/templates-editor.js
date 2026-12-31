/* صفحة الرسالة الواحدة: الحفظ التلقائي، وإدراج المتغيرات، وبيانات الصندوق، والمعاينة. الحفظ والنشر يعملان بلا هذا الملف. */
(function () {
    'use strict';

    const form = document.getElementById('editor');
    const frame = document.querySelector('iframe[data-mail]');
    const WAIT = 800;
    const RETRY = 8000;

    function all(selector, root) { return Array.from((root || document).querySelectorAll(selector)); }

    /* ---------- الحفظ التلقائي ---------- */

    let typed = 0;
    let kept = 0;
    let wait = 0;
    let running = null;
    let isLeaving = false;

    function isDirty() { return typed !== kept; }

    /* حال الحفظ في شريط النشر، ولقارئ الشاشة في سطر لا يُستبدل. */
    function say(text, isWrong) {
        const line = document.querySelector('.pub p');
        document.querySelector('[data-live-status]').textContent = text;
        if (!line) { return; }
        const words = document.createElement('span');
        words.textContent = text;
        line.replaceChildren(line.querySelector('svg'), words);
        line.closest('.pub').classList.toggle('wrong', isWrong === true);
    }

    function changed() {
        typed += 1;
        clearTimeout(wait);
        wait = setTimeout(push, WAIT);
        if (!running) { say(form.dataset.unsaved); }
    }

    async function send(at) {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' }, redirect: 'error', keepalive: true });
        if (response.status === 401 || response.status === 419) {
            // انتهت الجلسة: ما كُتب يبقى في التبويب، ويعود بعد الدخول وفتح الصفحة.
            remember();
            isLeaving = true;
            location.reload();
        }
        if (!response.ok) { throw new Error(String(response.status)); }
        const data = await response.json();
        kept = at;
        forget();
        swap(data.html);
        if (frame) { frame.contentWindow.location.replace(frame.src); }
        const line = document.querySelector('.pub p span');
        document.querySelector('[data-live-status]').textContent = line ? line.textContent : '';
    }

    /* حفظ واحد في كل مرة، وما كُتب أثناءه يُحفظ بعده. يعيد: هل حُفظ كل ما كُتب؟ */
    function push() {
        clearTimeout(wait);
        if (running) { return running.then(function (ok) { return ok && isDirty() ? push() : ok; }); }
        if (!isDirty()) { return Promise.resolve(true); }
        say(form.dataset.saving);
        running = send(typed).then(function () { return true; }, function () {
            remember();
            say(form.dataset.failed, true);
            wait = setTimeout(push, RETRY);
            return false;
        }).finally(function () { running = null; });

        return running.then(function (ok) { return ok && isDirty() ? push() : ok; });
    }

    /* ما عاد من الخادم يحل محل مثله. الحقول نفسها لا تُمس، فلا ينقطع من يكتب. */
    function swap(html) {
        const page = new DOMParser().parseFromString(html, 'text/html');

        all('[data-part]', page).forEach(function (fresh) {
            const old = document.querySelector('[data-part="' + fresh.dataset.part + '"]');
            if (!old || old.outerHTML === fresh.outerHTML) { return; }
            old.replaceWith(document.adoptNode(fresh));
            if (fresh.dataset.look !== undefined) { mark(fresh); }
        });
        const bar = page.querySelector('.pub');
        if (bar) { document.querySelector('.pub').replaceWith(document.adoptNode(bar)); }
        ['ask-publish', 'ask-discard'].forEach(function (id) {
            const old = document.getElementById(id);
            const fresh = page.getElementById(id);
            if (old) { old.remove(); }
            if (fresh) { document.querySelector('.page').append(document.adoptNode(fresh)); }
        });
    }

    /* لون الحقل من سطر حاله. */
    function mark(foot) {
        const field = foot.closest('[data-field]');
        field.classList.toggle('changed', foot.dataset.look === 'changed');
        field.classList.toggle('wrong', foot.dataset.look === 'wrong');
        all('.input', field).forEach(function (input) { input.toggleAttribute('aria-invalid', false); if (foot.dataset.look === 'wrong') { input.setAttribute('aria-invalid', 'true'); } });
    }

    /* ---------- ما لم يُحفظ لا يضيع ---------- */

    const place = 'templates.' + location.pathname;

    function remember() {
        const words = Array.from(new FormData(form).entries()).filter(function (pair) { return /^(fields|options)/.test(pair[0]); });
        try { sessionStorage.setItem(place, JSON.stringify(words)); } catch (error) { /* التخزين مغلق في هذا المتصفح. */ }
    }

    function forget() {
        try { sessionStorage.removeItem(place); } catch (error) { /* التخزين مغلق في هذا المتصفح. */ }
    }

    function recall() {
        let words = null;
        try { words = JSON.parse(sessionStorage.getItem(place)); } catch (error) { return; }
        if (!words) { return; }
        const facts = {};
        words.forEach(function (pair) {
            const fact = pair[0].match(/^fields\[facts\]\[(\w+)\]\[(\w+)\]$/);
            const input = fact ? null : form.elements[pair[0]];
            if (fact) { (facts[fact[1]] = facts[fact[1]] || {})[fact[2]] = pair[1]; }
            if (input && input.matches && !input.matches('[type=hidden]')) { input.value = pair[1]; }
        });
        const list = form.querySelector('[data-facts]');
        if (list) {
            list.replaceChildren();
            Object.values(facts).forEach(function (fact) { addFact(fact.key, fact.label); });
        }
        changed();
        say(form.dataset.back);
    }

    /* الرابط والنافذة ينتظران الحفظ، فتُفتح النافذة وفيها آخر تعديل. */
    function guard() {
        let isPassing = false;

        document.addEventListener('click', function (event) {
            const target = event.target.closest('a[href],button[popovertarget^="ask-"]');
            if (isPassing || !target || !isDirty() || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
            const again = target.id ? null : target.getAttribute('popovertarget');
            event.preventDefault();
            event.stopImmediatePropagation();
            push().then(function (ok) {
                const button = again ? document.querySelector('button[popovertarget="' + again + '"]') : target;
                if (!ok || !button) { return; }
                isPassing = true;
                button.click();
                isPassing = false;
            });
        }, true);
        document.addEventListener('submit', function (event) {
            const isKeeper = event.target === form && (!event.submitter || event.submitter.hidden);
            if (isKeeper) { event.preventDefault(); push(); return; }
            if (event.target === form || !isDirty()) { isLeaving = true; clearTimeout(wait); return; }
            event.preventDefault();
            push().then(function (ok) { if (ok) { event.target.requestSubmit(event.submitter); } });
        });
        window.addEventListener('beforeunload', function (event) {
            if (isLeaving || !isDirty()) { return; }
            push();
            event.preventDefault();
        });
        document.addEventListener('visibilitychange', function () { if (document.hidden && !isLeaving) { push(); } });
        window.addEventListener('online', push);
    }

    /* ---------- المتغيرات والخط الغامق ---------- */

    function insertion() {
        let last = null;

        form.addEventListener('focusin', function (event) { if (event.target.matches('[data-words]')) { last = event.target; } });
        all('[data-vars]').forEach(function (bar) {
            bar.hidden = false;
            const main = all('[data-words]', bar.closest('.panel')).reverse().find(function (field) { return field.matches('textarea') && bar.compareDocumentPosition(field) & Node.DOCUMENT_POSITION_PRECEDING; }) || bar.closest('.panel').querySelector('[data-words]');
            // يبقى التحديد في الحقل أثناء الضغط.
            bar.addEventListener('mousedown', function (event) { event.preventDefault(); });
            bar.addEventListener('click', function (event) {
                const button = event.target.closest('button');
                if (!button) { return; }
                const isBold = button.matches('[data-bold]');
                const isFor = last && (isBold ? last.matches('[data-rich]') : [undefined, '', button.dataset.word].includes(last.dataset.words));
                const field = isFor ? last : main;
                insert(field, isBold ? null : '{' + button.dataset.word + '}');
            });
        });
    }

    function insert(field, word) {
        const from = field.selectionStart;
        const to = field.selectionEnd;
        const chosen = field.value.slice(from, to);
        field.focus();
        if (word === null) {
            field.setRangeText('*' + chosen + '*', from, to, 'end');
            field.setSelectionRange(from + 1, from + 1 + chosen.length);
        } else {
            field.setRangeText(word, from, to, 'end');
        }
        changed();
    }

    /* ---------- بيانات الصندوق ---------- */

    let rows = 1000;

    function addFact(key, label) {
        const chip = Array.from(form.querySelectorAll('[data-fact]')).find(function (one) { return one.dataset.fact === key; });
        const row = document.querySelector('[data-fact-row]').content.firstElementChild.cloneNode(true);
        rows += 1;
        all('[name]', row).forEach(function (input) { input.name = input.name.replace('ROW', rows); });
        const word = chip ? chip.dataset.word : key;
        const name = label === undefined ? word.charAt(0).toUpperCase() + word.slice(1) : label;
        row.querySelector('[data-fact-key]').value = key;
        row.querySelector('.input').value = name;
        row.querySelector('.val bdi').textContent = '{' + word + '}';
        const drop = row.querySelector('[data-drop]');
        drop.hidden = false;
        drop.setAttribute('aria-label', drop.getAttribute('aria-label').trim() + ' ' + name);
        form.querySelector('[data-facts]').append(row);
        if (chip) { chip.hidden = true; }

        return row;
    }

    function facts() {
        const list = form.querySelector('[data-facts]');
        if (!list) { return; }
        const more = form.querySelector('[data-more-facts]');
        const chips = document.getElementById(more.getAttribute('aria-controls'));
        const open = function (isOpen) { chips.hidden = !isOpen; more.setAttribute('aria-expanded', String(isOpen)); };

        more.hidden = false;
        all('[data-drop]', list).forEach(function (button) { button.hidden = false; });
        more.addEventListener('click', function () { open(chips.hidden); });
        chips.addEventListener('click', function (event) {
            const chip = event.target.closest('[data-fact]');
            if (!chip) { return; }
            const input = addFact(chip.dataset.fact).querySelector('.input');
            open(false);
            input.focus();
            input.select();
            changed();
        });
        list.addEventListener('click', function (event) {
            const button = event.target.closest('[data-drop]');
            if (!button) { return; }
            const row = button.closest('li');
            const key = row.querySelector('[data-fact-key]').value;
            all('[data-fact]', chips).filter(function (chip) { return chip.dataset.fact === key; }).forEach(function (chip) { chip.hidden = false; });
            const next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            (next ? next.querySelector('[data-drop]') : more).focus();
            changed();
        });
    }

    /* ---------- المعاينة ---------- */

    const DESK = 660;
    const PHONE = 390;
    /* فراغ تحت الرسالة داخل الإطار، فيأخذ خلفيتها في الوضعين. */
    const FOOT = 24;
    let size = 'phone';

    /* الجوال بعرض البطاقة أو أضيق، والكمبيوتر بعرضه الحقيقي مصغّرًا. والارتفاع بقدر الرسالة. */
    function fit() {
        const page = frame.contentDocument;
        const room = frame.parentElement.clientWidth;
        if (!page || !page.body || !room) { return; }
        const width = size === 'desk' ? Math.max(DESK, room) : (room < DESK ? room : PHONE);
        const scale = Math.min(1, room / width);
        frame.style.width = width + 'px';
        frame.style.height = '0px';
        const height = page.documentElement.scrollHeight + FOOT;
        frame.style.height = height + 'px';
        frame.style.transform = scale < 1 ? 'scale(' + scale + ')' : '';
        frame.parentElement.style.height = Math.ceil(height * scale) + 'px';
    }

    function preview() {
        if (!frame) { return; }
        const sizes = document.querySelector('[data-sizes]');
        const loaded = function () {
            const page = frame.contentDocument;
            if (!page) { return; }
            // روابط المعاينة مثال لا تفتح شيئًا.
            all('a[href]', page).forEach(function (link) { link.removeAttribute('href'); });
            fit();
            page.fonts.ready.then(fit);
        };

        frame.addEventListener('load', loaded);
        loaded();
        window.addEventListener('resize', fit);
        sizes.hidden = false;
        sizes.addEventListener('click', function (event) {
            const button = event.target.closest('button');
            if (!button) { return; }
            size = button.dataset.size;
            all('button', sizes).forEach(function (one) { one.setAttribute('aria-pressed', String(one === button)); });
            fit();
        });
    }

    /* في الجوال: التعديل أو المعاينة. */
    function swapping() {
        const pane = document.querySelector('.tedit');
        const buttons = all('[data-swap]');
        const show = function (key) {
            pane.dataset.show = key;
            buttons.forEach(function (button) { button.setAttribute('aria-pressed', String(button.dataset.swap === key)); });
            if (frame) { fit(); }
        };

        pane.classList.add('one');
        show('edit');
        buttons.forEach(function (button) { button.addEventListener('click', function () { show(button.dataset.swap); }); });
    }

    const filters = document.querySelector('[data-filters]');
    if (filters) { filters.addEventListener('change', function () { filters.requestSubmit(); }); }
    if (!form) { return; }

    form.addEventListener('input', changed);
    all('[data-part][data-look]').forEach(mark);
    facts();
    insertion();
    preview();
    swapping();
    guard();
    recall();
}());
