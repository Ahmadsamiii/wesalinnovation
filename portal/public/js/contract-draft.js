/*
 * صياغة المواد: يُحفظ النص في الخادم بعد توقف الكتابة بثانية، وقبل الانتقال إلى مادة أخرى.
 * وما كُتب ولم يُحفظ يبقى في التبويب حتى يُحفظ، ولو انتهت الجلسة أو انقطع الاتصال.
 */
(function () {
    'use strict';

    const WAIT = 1200;
    const { all, request, show, kept, once } = window.Contract;
    const form = document.getElementById('part-form');
    const key = form.dataset.key;
    const loaded = form.elements.loaded;
    const status = document.querySelector('[data-saved]');
    const error = document.querySelector('[data-save-error]');
    const dialog = document.querySelector('[data-leave]');
    const addBox = document.getElementById('add-clause');
    const addButton = document.querySelector('[data-add-clause]');
    let timer = null;
    let dirty = false;
    let running = null;
    let target = null;
    /* بند أُضيف، وبنود حُذفت، ووصلت إلى الخادم. تُعاد الصفحة بعدها، فلا يُرسل ذلك مرة أخرى. */
    let joined = false;
    let gone = [];

    /* خانة لم تُكتب قيمتها بعد تُقبل فارغة، ولا يُفرغ بند مكتوب. */
    const must = function (id, removed) {
        const field = form.elements['blocks[' + id + ']'];
        field.required = !removed && !field.placeholder;
    };
    const isText = function (field) { return /^(title$|name$|blocks|cells)/.test(field.name); };
    const texts = function () { return Array.from(form.elements).filter(isText); };
    const removals = function () {
        return all('[name="remove[]"]:checked', form).map(function (box) { return box.value; }).filter(function (id) { return !gone.includes(id); });
    };
    let removedPart = false;
    const dropped = function () { return !removedPart && Boolean(form.elements.drop && form.elements.drop.checked); };
    const added = function () { return form.elements.add && !joined ? form.elements.add.value.trim() : ''; };
    const removed = function () { return gone.concat(removals()).map(function (id) { return 'blocks[' + id + ']'; }); };
    /* البند الجديد والحذف يغيران ترقيم المادة، فلا يُحفظان تلقائيًا، بل بزر الحفظ أو عند المغادرة. */
    const structural = function () { return removals().length > 0 || added() !== '' || dropped(); };
    const pending = function () { return dirty || structural(); };

    function values() {
        const found = texts().map(function (field) { return [field.name, field.value.trim()]; });

        return { text: found, add: added(), remove: removals() };
    }

    function remember() {
        if (pending()) { kept.set(key, { loaded: loaded.value, values: values() }); } else { kept.drop(key); }
    }

    /* بند أُفرغ من نصه ولم يُختر حذفه. */
    function emptied() {
        const names = removed();

        return texts().find(function (field) { return field.required && !field.value.trim() && !names.includes(field.name); });
    }

    function payload(whole) {
        const data = new FormData(form);
        ['reason', 'add', 'drop', 'remove[]'].concat(removed()).forEach(function (name) { data.delete(name); });

        if (whole) {
            if (added()) { data.set('add', added()); }
            if (dropped()) { data.set('drop', '1'); }
            removals().forEach(function (id) { data.append('remove[]', id); });
        }

        return data;
    }

    /* ما أُرسل من إضافة أو حذف لا يتغير حتى يصل الرد. وما يُكتب بعده يُحفظ في المرة التالية. */
    function lock(add, ids, on) {
        if (add) { form.elements.add.readOnly = on; }
        all('[name="remove[]"]', form).forEach(function (box) { if (ids.includes(box.value)) { box.disabled = on; } });
    }

    function refuse(message) {
        status.textContent = '';
        show(error, message);

        return false;
    }

    async function save(whole) {
        clearTimeout(timer);
        while (running) { await running; }
        if (!(whole ? pending() : dirty)) { return true; }
        /* المادة المعلّمة للحذف لا تُحفظ تلقائيًا، فنصها الفارغ يُرفض. تُحذف بزر الحفظ. */
        if (!whole && dropped()) { return true; }
        if (!dropped() && emptied()) { return refuse(error.dataset.empty); }
        dirty = false;
        status.textContent = status.dataset.saving;
        const [add, ids] = whole ? [added() !== '', removals()] : [false, []];
        const dropping = whole && dropped();
        const sent = request('POST', form.dataset.save, payload(whole));
        lock(add, ids, true);
        if (dropping) { form.elements.drop.disabled = true; }
        running = sent.then(function (reply) {
            loaded.value = reply.loaded;
            joined = joined || add;
            removedPart = removedPart || dropping;
            gone = gone.concat(ids);
            status.textContent = pending() ? '' : status.dataset.done;
            show(error, '');
            remember();

            return true;
        }, function (problem) {
            dirty = true;
            lock(add, ids, false);
            if (dropping) { form.elements.drop.disabled = false; }
            // يلزم تحديث الصفحة لعرض النص الجديد، وما كُتب محفوظ في التبويب.
            if (problem.status === 409) { form.dataset.left = '1'; }

            return refuse(problem.text || error.dataset.failed);
        });
        const saved = await running;
        running = null;

        return saved;
    }

    function changed(event) {
        const field = event.target;
        if (field.name === 'remove[]') { must(field.value, field.checked); }
        if (isText(field)) { dirty = true; }
        remember();
        show(error, !dropped() && emptied() ? error.dataset.empty : '');
        if (!isText(field)) { return; }
        status.textContent = '';
        clearTimeout(timer);
        if (form.dataset.save) { timer = setTimeout(save, WAIT); }
    }

    function go(url) {
        dirty = false;
        form.dataset.left = '1';
        location.href = url;
    }

    /* رابط إلى صفحة أخرى: يُحفظ النص أولًا. البند الجديد والحذف وما تعذّر حفظه يُسأل عنه. */
    async function leave(event) {
        const link = event.target.closest('a[href]');
        if (!link || !pending() || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
        event.preventDefault();
        if (form.dataset.save && !structural() && await save()) { go(link.href); return; }
        target = link.href;
        dialog.showModal();
    }

    async function answer(event) {
        const button = event.target.closest('button');
        if (!button) { return; }
        dialog.close();
        if (button.hasAttribute('data-drop')) { kept.drop(key); go(target); return; }
        if (!button.hasAttribute('data-keep')) { return; }
        if (await save(true)) { go(target); } else { error.scrollIntoView({ block: 'center' }); }
    }

    /*
     * الحفظ يسبق الإرسال دائمًا، فإن رُفض بقي النص في الصفحة. وبعده لا يحمل الإرسال نص المادة،
     * وزر الحفظ يعيد فتح المادة إن تغير ترقيمها.
     */
    async function submit(event) {
        const button = event.submitter;
        if (!form.dataset.save) { dirty = false; form.dataset.left = '1'; return; }
        const sends = button && button.hasAttribute('formaction');
        if (sends && !running && !pending()) { without(true); return; }
        event.preventDefault();
        const moved = structural();
        const dropping = dropped();
        if (!await save(true)) { error.scrollIntoView({ block: 'center' }); return; }
        // مادة حُذفت: لا يعود الرفض إلى صفحتها.
        if (sends && dropping) { form.insertAdjacentHTML('beforeend', '<input type="hidden" name="dropped" value="1">'); }
        if (sends) { form.requestSubmit(button); return; }
        if (dropping) { kept.drop(key); go(form.dataset.here.split('?')[0] + '?dropped=1'); return; }
        if (moved) { kept.set(key + '.saved', true); go(form.dataset.here); return; }
        status.textContent = status.dataset.done;
    }

    function without(off) {
        texts().concat(form.elements.part, loaded).forEach(function (field) { field.disabled = off; });
    }

    /* نماذج أخرى في الصفحة، مثل تحديث بيانات الجهة، تنتظر حفظ ما كُتب. */
    async function other(event) {
        if (event.target === form || !form.dataset.save || !event.target.closest('main') || !pending()) { return; }
        event.preventDefault();
        if (await save(true)) { event.target.requestSubmit(event.submitter); } else { error.scrollIntoView({ block: 'center' }); }
    }

    function fill(left) {
        const text = new Map(left.values.text);
        texts().forEach(function (field) { if (text.has(field.name)) { field.value = text.get(field.name); } });
        all('[name="remove[]"]', form).forEach(function (box) {
            box.checked = left.values.remove.includes(box.value);
            must(box.value, box.checked);
        });
        if (form.elements.add) { form.elements.add.value = left.values.add; }
        openAdd();
        dirty = true;
        remember();
        if (form.dataset.save) { timer = setTimeout(save, WAIT); }
    }

    function openAdd(asked) {
        if (!addButton || !(asked || added())) { return; }
        addBox.hidden = false;
        addButton.hidden = true;
        if (asked) { form.elements.add.focus(); }
    }

    /* نص لم يُحفظ من قبل: يعود وحده إن لم تتغير المادة، وإلا يُعرض الخيار فلا يحل محل نص غيره. */
    function restore() {
        const left = kept.get(key);
        const same = left && JSON.stringify(left.values) === JSON.stringify(values());
        if (kept.get(key + '.saved')) { kept.drop(key + '.saved'); status.textContent = status.dataset.done; }
        if (!left || same || form.dataset.fresh) { kept.drop(key); return; }
        const box = document.querySelector(left.loaded === loaded.value ? '[data-restored]' : '[data-older]');
        box.hidden = false;
        if (left.loaded === loaded.value) { fill(left); return; }
        box.querySelector('[data-use]').addEventListener('click', function () { box.hidden = true; fill(left); texts()[0].focus(); });
        box.querySelector('[data-forget]').addEventListener('click', function () { box.hidden = true; kept.drop(key); texts()[0].focus(); });
    }

    form.addEventListener('input', changed);
    form.addEventListener('submit', submit);
    document.addEventListener('submit', other);
    document.addEventListener('click', leave);
    dialog.addEventListener('click', answer);
    // الخروج التلقائي وانتهاء الجلسة لا يوقفهما سؤال، فما كُتب محفوظ في التبويب.
    window.addEventListener('beforeunload', function (event) {
        const ending = window.Contract.expired || document.querySelector('.idle[open]');
        if (pending() && !form.dataset.left && !ending) { event.preventDefault(); }
    });
    window.addEventListener('pageshow', function () {
        if (joined || gone.length) { form.dataset.left = '1'; location.reload(); return; }
        without(false);
        delete form.dataset.left;
    });
    if (location.search.includes('dropped=')) { history.replaceState(null, '', location.pathname); }
    if (addButton) { addButton.addEventListener('click', function () { openAdd(true); }); }
    once(form);
    openAdd();
    restore();
})();
