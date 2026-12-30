/* مراجعة المسودة: ملاحظة على النص المحدد، تُحفظ في الخادم عند كتابتها، ثم الإرسال أو الاعتماد. */
(function () {
    'use strict';

    const page = JSON.parse(document.getElementById('review-data').textContent);
    const { all, request, show, kept, once, text } = window.Contract;
    const say = page.text;
    const one = function (selector, root) { return (root || document).querySelector(selector); };
    const editor = one('[data-editor]');
    const addButton = one('[data-add]');
    const errorBox = one('[data-error]');
    const phone = window.matchMedia('(max-width:900px)');
    const legal = page.mode === 'legal';
    const canWrite = page.canAct && !legal;

    let notes = page.notes;
    let draft = null;
    let active = null;
    let opener = null;
    let selection = null;
    let pressed = false;
    let saving = false;
    let covered = [];

    /* علامة الاتجاه بعد شعار الريال تبقيه يسار الرقم، وتسقط أحيانًا مما كتبه المستخدم أو حدده. */
    function shown(value) { return value.replace(/(\d\s)\u20C1(?!\u200F)/g, '$1\u20C1\u200F'); }

    function quote(segments) { return segments.map(function (part) { return part.q; }).join('\n'); }

    function count(n) {
        const form = n === 1 ? 'one' : n === 2 ? 'two' : n <= 10 ? 'few' : 'many';

        return say.count[form].replace(':n', n);
    }

    function status(message) { one('[data-status]').textContent = message; }

    /* التظليل: الملاحظات المفتوحة، ومعها ما يُكتب الآن. */
    function paint() {
        const marks = notes.filter(function (note) { return !note.resolved && !(draft && draft.id === note.id); }).map(function (note) {
            return { id: note.id, segments: note.segments, classes: (note.kind === 'edit' ? ['edit'] : []).concat(note.id === active ? 'on' : []) };
        });
        if (draft) { marks.push({ id: 'draft', segments: draft.segments, classes: ['tmp'] }); }
        text.paint(marks);
    }

    /* الخطوة التالية بحسب الملاحظات: اعتماد، أو إرسال، أو معالجة ما بقي. */
    function step() {
        if (legal) {
            const open = notes.filter(function (note) { return note.sent && !note.resolved; }).length;

            return open ? { help: say.legal_help.replace(':count', count(open)) }
                : { help: page.notes.length ? say.legal_ready : page.help, label: page.approve, send: true, intent: 'approve' };
        }
        const unsent = notes.filter(function (note) { return note.mine && !note.sent; }).length;

        return unsent ? { help: say.with_notes.replace(':count', count(unsent)), label: say.send.replace(':count', unsent), send: true, intent: 'notes' }
            : { help: page.help, label: page.approve, send: false, intent: 'approve' };
    }

    function drawStep() {
        const next = step();
        one('[data-help]').textContent = next.help;
        one('[data-total]') && (one('[data-total]').textContent = notes.filter(function (note) { return !note.resolved; }).length);
        if (!page.canAct) { return; }
        one('[data-intent]').value = next.intent;
        all('[data-main]').forEach(function (button) {
            button.hidden = !next.label;
            button.classList.toggle('send', Boolean(next.send));
            one('span', button).textContent = next.label || '';
        });
        const box = one('[data-reason-box]');
        if (box) {
            box.hidden = next.intent !== 'approve' || !next.label;
            one('[data-reason]', box).disabled = box.hidden;
        }
    }

    function actions(note) {
        const open = !note.resolved;
        if (legal) {
            const single = note.kind === 'edit' && note.segments.length === 1 && note.segments[0].b > note.segments[0].a;

            return open && page.canAct ? ['show', 'done', 'part'].concat(single ? 'apply' : []) : open ? ['show'] : [];
        }

        return (open ? ['show'] : []).concat(canWrite && note.mine && !note.sent ? ['change', 'delete'] : []);
    }

    function settledText(note) {
        if (note.resolved) { return note.resolved === 'applied' ? say.was_applied : say.was_done; }

        return note.sent && !legal ? say.was_sent : '';
    }

    function card(note) {
        const node = document.getElementById('note-card').content.firstElementChild.cloneNode(true);
        const field = function (name) { return one('[data-f="' + name + '"]', node); };
        const allowed = actions(note);
        node.id = 'note-' + note.id;
        node.dataset.id = note.id;
        node.classList.toggle('on', note.id === active);
        field('initial').textContent = Array.from(note.author.name)[0] || '';
        field('name').textContent = note.author.name;
        field('title').textContent = note.author.title || '';
        field('kind').textContent = say[note.kind];
        field('kind').classList.toggle('soft', note.kind === 'edit');
        field('place').textContent = text.place(note.segments, say);
        field('quote').textContent = shown(quote(note.segments));
        field('quote').classList.toggle('edit', note.kind === 'edit');
        field('body').textContent = shown(note.body);
        field('inside').hidden = !note.internal;
        field('settled').hidden = !settledText(note);
        one('span', field('settled')).textContent = settledText(note);
        all('[data-do]', node).forEach(function (button) { button.hidden = !allowed.includes(button.dataset.do); });
        if (legal) { one('[data-do=part]', node).href = page.draft + '?part=' + note.segments[0].u.split('.')[0]; }

        return node;
    }

    function draw() {
        paint();
        drawStep();
        one('[data-notes]').replaceChildren.apply(one('[data-notes]'), notes.map(card));
        one('[data-empty]').hidden = notes.length > 0;
    }

    function drawEditor() {
        const edit = draft.kind === 'edit';
        one('[data-editor-title]').textContent = draft.id ? say.change_title : say.new;
        one('[data-place-of]').textContent = text.place(draft.segments, say);
        one('[data-quote]').textContent = shown(quote(draft.segments));
        one('[data-quote]').classList.toggle('edit', edit);
        one('[data-body-label]').textContent = edit ? say.new_text : say.write;
        one('[name=kind][value=' + draft.kind + ']', editor).checked = true;
        one('[name=body]', editor).value = draft.body;
        editor.hidden = false;
        // على الشاشة تحل الكتابة محل بقية اللوحات، وعلى الجوال تغطيها نافذة سفلية.
        one('.decision').hidden = true;
        one('#notes').hidden = !phone.matches;
        one('[data-bar]').hidden = true;
        addButton.hidden = true;
        cover();
    }

    /* نافذة الجوال تغطي الصفحة، فلا يصل التركيز ولا قارئ الشاشة إلى ما تحتها. */
    function cover() {
        covered.forEach(function (node) { node.inert = false; });
        covered = [];
        const modal = phone.matches && !editor.hidden;
        if (modal) { editor.setAttribute('aria-modal', 'true'); } else { editor.removeAttribute('aria-modal'); }
        for (let node = editor; modal && node !== document.body; node = node.parentElement) {
            covered = covered.concat(Array.from(node.parentElement.children).filter(function (other) { return other !== node && !other.inert; }));
        }
        covered.forEach(function (node) { node.inert = true; });
    }

    function open(next) {
        // ملاحظة قيد الكتابة أو الحفظ لا تُستبدل بغيرها.
        if (saving || (draft && draft.body.trim())) { one('[name=body]', editor).focus(); return; }
        opener = document.activeElement;
        draft = next;
        show(one('[data-editor-error]'), '');
        paint();
        drawEditor();
        window.getSelection().removeAllRanges();
        one('[name=body]', editor).focus({ preventScroll: true });
        remember();
    }

    function remember() { kept.set(page.key, draft); }

    function close() {
        if (saving) { return; }
        draft = null;
        kept.drop(page.key);
        editor.hidden = true;
        cover();
        ['.decision', '#notes', '[data-bar]'].forEach(function (selector) { one(selector).hidden = false; });
        draw();
        const target = opener && opener.isConnected && opener !== document.body ? opener : one('#notes');
        target.focus({ preventScroll: true });
    }

    /* عند اختيار «تعديل مقترح» يبدأ الحقل بالنص الأصلي ليُعدَّل عليه. */
    function switchKind(kind) {
        const field = one('[name=body]', editor);
        const original = quote(draft.segments);
        if (kind === 'edit' && !field.value.trim()) { field.value = original; }
        if (kind === 'note' && field.value === original) { field.value = ''; }
        draft.kind = kind;
        draft.body = field.value;
        drawEditor();
        field.focus({ preventScroll: true });
        remember();
    }

    /* ما أُرسل هو ما يُحفظ: لا يتغير النص ولا تُغلق النافذة حتى يصل الرد. */
    function lock(on) {
        saving = on;
        one('[name=body]', editor).readOnly = on;
        all('button,[name=kind]', editor).forEach(function (field) { field.disabled = on; });
    }

    async function save(event) {
        event.preventDefault();
        const field = one('[name=body]', editor);
        const invalid = !field.value.trim();
        field.setAttribute('aria-invalid', String(invalid));
        show(one('[data-editor-error]'), invalid ? say.empty : '');
        if (invalid || saving) { field.focus(); return; }
        const sent = draft;
        lock(true);
        try {
            const body = { version: page.version, kind: sent.kind, segments: sent.segments, body: field.value.trim() };
            const reply = sent.id ? await request('PATCH', page.url + '/' + sent.id, body) : await request('POST', page.url, body);
            notes = sent.id ? notes.map(function (note) { return note.id === sent.id ? reply.note : note; }) : notes.concat(reply.note);
            lock(false);
            close();
            status(say.saved);
        } catch (error) {
            lock(false);
            show(one('[data-editor-error]'), error.text || say.failed);
            // الزر المعطّل يفقد التركيز، فيعود إلى النص.
            field.focus({ preventScroll: true });
        }
    }

    async function act(name, note) {
        show(errorBox, '');
        try {
            if (name === 'delete') {
                await request('DELETE', page.url + '/' + note.id);
                notes = notes.filter(function (other) { return other !== note; });
            } else {
                const reply = await request('POST', page.url + '/' + note.id + '/resolve', { action: name });
                text.rewrite(reply.units);
                notes = reply.notes;
                status(name === 'apply' ? say.was_applied : say.was_done);
            }
            draw();
            one('#notes').focus({ preventScroll: true });
        } catch (error) {
            show(errorBox, error.text || say.action_failed);
            one('.decision').scrollIntoView({ block: 'nearest', behavior: window.Contract.glide });
        }
    }

    function focusNote(id, showText) {
        active = id;
        draw();
        const target = showText ? one('mark[data-note="' + id + '"]') : document.getElementById('note-' + id);
        if (target) { target.scrollIntoView({ block: showText ? 'center' : 'nearest', behavior: window.Contract.glide }); }
    }

    function onNotes(event) {
        const button = event.target.closest('button[data-do]');
        if (!button || button.disabled) { return; }
        const id = Number(button.closest('.note').dataset.id);
        const note = notes.find(function (other) { return other.id === id; });
        if (button.dataset.do === 'show') { focusNote(id, true); return; }
        if (button.dataset.do === 'change') { open({ id: id, kind: note.kind, segments: note.segments, body: note.body }); return; }
        button.disabled = true;
        act(button.dataset.do, note).finally(function () { button.disabled = false; });
    }

    /* الزر العائم فوق النص المحدد. مكانه على الجوال ثابت أسفل الشاشة من ملف الأنماط. */
    function float() {
        if (pressed) { return; }
        selection = draft ? null : text.selected();
        addButton.hidden = !selection;
        if (!selection || phone.matches) { addButton.removeAttribute('style'); return; }
        const box = window.getSelection().getRangeAt(0).getBoundingClientRect();
        const width = addButton.offsetWidth;
        addButton.style.top = window.scrollY + Math.max(box.top - 58, 8) + 'px';
        addButton.style.left = Math.min(Math.max(box.left + box.width / 2 - width / 2, 8), document.documentElement.clientWidth - width - 8) + 'px';
    }

    function watchSelection() {
        let timer;
        document.addEventListener('selectionchange', function () {
            clearTimeout(timer);
            timer = setTimeout(float, 120);
        });
        // لمس الزر يلغي التحديد في بعض الجوالات قبل وصول الضغطة، فيُحفظ ما حُدد لحظة اللمس.
        addButton.addEventListener('pointerdown', function (event) { pressed = true; event.preventDefault(); });
        document.addEventListener('pointerup', function () { setTimeout(function () { pressed = false; }, 400); });
        addButton.addEventListener('click', function () {
            pressed = false;
            if (selection) { open({ id: null, kind: 'note', segments: selection, body: '' }); }
        });
    }

    /* لوحة المفاتيح في الجوال تغطي أسفل الصفحة، فترتفع النافذة فوقها. */
    function aboveKeyboard() {
        const view = window.visualViewport;
        if (!view) { return; }
        const place = function () {
            const hidden = phone.matches ? Math.max(0, window.innerHeight - view.height - view.offsetTop) : 0;
            editor.style.bottom = hidden ? hidden + 'px' : '';
            editor.style.maxHeight = hidden ? view.height - 12 + 'px' : '';
        };
        view.addEventListener('resize', place);
        view.addEventListener('scroll', place);
    }

    function writing() {
        watchSelection();
        aboveKeyboard();
        phone.addEventListener('change', function () { if (draft) { drawEditor(); } });
        all('[data-note-on]').forEach(function (button) {
            button.addEventListener('click', function () { open({ id: null, kind: 'note', segments: text.whole(button.dataset.noteOn), body: '' }); });
        });
        all('[name=kind]', editor).forEach(function (radio) { radio.addEventListener('change', function () { switchKind(radio.value); }); });
        one('[name=body]', editor).addEventListener('input', function (event) { draft.body = event.target.value; remember(); });
        one('[data-editor-form]').addEventListener('submit', save);
        one('[data-cancel]').addEventListener('click', close);
        editor.addEventListener('keydown', function (event) { if (event.key === 'Escape') { close(); } });
        const left = kept.get(page.key);
        if (left && left.segments && (!left.id || notes.some(function (note) { return note.id === left.id; }))) { open(left); }
    }

    one('[data-notes]').addEventListener('click', onNotes);
    text.doc.addEventListener('click', function (event) {
        const mark = event.target.closest('mark');
        if (mark && mark.dataset.note !== 'draft' && window.getSelection().isCollapsed) { focusNote(Number(mark.dataset.note), false); }
    });
    all('#decision').forEach(once);
    draw();
    if (canWrite) { writing(); }
})();
