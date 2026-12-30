/*
 * التوقيع برسمه أو برفع صورته. الرسم خطوط بالفأرة أو الإصبع أو القلم داخل SVG له مقاس ثابت، فيبقى التوقيع
 * كما هو عند تدوير الجوال. ترسل النقاط نفسها لا صورة، وتبقى في التبويب حتى يكتمل التوقيع.
 */
(function () {
    'use strict';

    const MAX_LINES = 60;
    const MAX_POINTS = 4000;
    const MIN_STEP = 1.2;
    const SVG = 'http://www.w3.org/2000/svg';
    const PHONE_HEIGHT = 260;

    const { show, kept, once, glide } = window.Contract;
    const form = document.getElementById('sign-form');
    const pad = form.querySelector('[data-pad]');
    const ink = pad.querySelector('g');
    const field = form.querySelector('[name=strokes]');
    const width = form.querySelector('[data-width]');
    const error = form.querySelector('[data-sign-error]');
    const key = form.dataset.key;
    const photo = window.Contract.signaturePhoto(form, key + '.image');
    const drawing = read(field.value) || read(kept.get(key)) || { w: 420, h: window.innerWidth < 600 ? PHONE_HEIGHT : 170, width: Number(width.value), lines: [] };
    let current = null;
    let pointer = null;

    /* يعود التوقيع كما رُسم بعد رفض الخادم، أو تحديث الصفحة، أو الرجوع من صفحة الرمز. */
    function read(text) {
        try {
            const old = JSON.parse(text);

            return old && Array.isArray(old.lines) && old.w && old.h ? old : null;
        } catch (problem) { return null; }
    }

    function round(value) { return Math.round(value * 10) / 10; }

    function points() { return drawing.lines.reduce(function (sum, line) { return sum + line.length; }, 0); }

    /* منحنى يمر بمنتصف كل نقطتين، فيظهر الخط ناعمًا. */
    function path(line) {
        if (line.length === 1) { return 'M' + line[0].join(' ') + 'h.01'; }
        let d = 'M' + line[0].join(' ');
        for (let i = 1; i < line.length - 1; i++) {
            d += 'Q' + line[i].join(' ') + ' ' + (line[i][0] + line[i + 1][0]) / 2 + ' ' + (line[i][1] + line[i + 1][1]) / 2;
        }

        return d + 'L' + line[line.length - 1].join(' ');
    }

    function draw() {
        ink.setAttribute('stroke-width', drawing.width);
        ink.replaceChildren.apply(ink, drawing.lines.map(function (line) {
            const node = document.createElementNS(SVG, 'path');
            node.setAttribute('d', path(line));

            return node;
        }));
        const empty = drawing.lines.length === 0;
        form.querySelector('.hint').hidden = !empty;
        form.querySelectorAll('[data-undo],[data-clear]').forEach(function (button) { button.disabled = empty; });
        field.value = empty ? '' : JSON.stringify(drawing);
        if (empty) { kept.drop(key); }
    }

    function at(event) {
        const spot = new DOMPoint(event.clientX, event.clientY).matrixTransform(pad.getScreenCTM().inverse());

        return [round(Math.min(Math.max(spot.x, 0), drawing.w)), round(Math.min(Math.max(spot.y, 0), drawing.h))];
    }

    function start(event) {
        if (pointer !== null || !event.isPrimary || event.button !== 0) { return; }
        event.preventDefault();
        if (drawing.lines.length >= MAX_LINES || points() >= MAX_POINTS) { show(error, error.dataset.full); return; }
        show(error, '');
        pointer = event.pointerId;
        pad.setPointerCapture(pointer);
        current = [at(event)];
        drawing.lines.push(current);
        draw();
    }

    function move(event) {
        if (event.pointerId !== pointer) { return; }
        const passed = event.getCoalescedEvents ? event.getCoalescedEvents() : [];
        let room = MAX_POINTS - points();
        (passed.length ? passed : [event]).forEach(function (step) {
            const last = current[current.length - 1];
            const next = at(step);
            if (room < 1 || Math.hypot(next[0] - last[0], next[1] - last[1]) < MIN_STEP) { return; }
            current.push(next);
            room--;
        });
        draw();
    }

    function end(event) {
        if (event.pointerId === pointer) { pointer = null; kept.set(key, field.value); }
    }

    function remove(count) {
        drawing.lines.splice(-count, count);
        draw();
        if (field.value) { kept.set(key, field.value); }
    }

    pad.setAttribute('viewBox', '0 0 ' + drawing.w + ' ' + drawing.h);
    // الإطار بعرض مساحة الرسم نفسها، فلا يبقى فيه جزء لا يقبل الرسم بعد التدوير.
    pad.parentElement.style.setProperty('--ratio', drawing.w / drawing.h);
    width.value = drawing.width;
    pad.addEventListener('pointerdown', start);
    pad.addEventListener('pointermove', move);
    ['pointerup', 'pointercancel'].forEach(function (type) { pad.addEventListener(type, end); });
    // متصفحات قديمة تمرر الصفحة رغم touch-action.
    pad.addEventListener('touchmove', function (event) { event.preventDefault(); }, { passive: false });
    width.addEventListener('input', function () { drawing.width = Number(width.value); draw(); if (field.value) { kept.set(key, field.value); } });
    form.querySelector('[data-undo]').addEventListener('click', function () { remove(1); });
    form.querySelector('[data-clear]').addEventListener('click', function () { remove(drawing.lines.length); });
    /* يظهر ما يخص الطريقة المختارة، ولا يُرسل غيره. */
    function choose(way) {
        form.querySelector('[name=way][value=' + way + ']').checked = true;
        form.querySelectorAll('[data-way]').forEach(function (part) { part.hidden = part.dataset.way !== way; });
        field.disabled = way === 'upload';
        form.querySelector('[name=image]').disabled = way !== 'upload';
        show(error, '');
        kept.set(key + '.way', way);
    }

    form.querySelectorAll('[name=way]').forEach(function (radio) { radio.addEventListener('change', function () { choose(radio.value); }); });
    choose(kept.get(key + '.way') === 'upload' ? 'upload' : 'draw');
    form.addEventListener('submit', function (event) {
        const upload = field.disabled;
        const missing = upload ? photo.missing() : (drawing.lines.length ? '' : error.dataset.empty);
        if (!missing) { return; }
        event.preventDefault();
        show(error, missing);
        (upload ? photo.area : pad).scrollIntoView({ block: 'center', behavior: glide });
    });
    once(form);
    draw();
})();
