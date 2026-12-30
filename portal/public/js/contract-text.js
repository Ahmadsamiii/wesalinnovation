/*
 * نص العقد: وحداته (بند، أو فقرة، أو خلية، أو عنوان)، وتحويل ما حدده القارئ إلى مواضع،
 * وتظليل المواضع. المواضع في الخادم بعدد الأحرف، وفي المتصفح بوحدات UTF-16.
 */
(function () {
    'use strict';

    const doc = document.getElementById('doc');
    /* الخانة الناقصة في النص أحرف بلا عرض بعدد نقاطها، فتبقى المواضع كما في الخادم، وتظهر مكانها عبارتها. */
    const HIDDEN = '\u2060';
    const units = new Map(window.Contract.all('[data-u]', doc).map(function (node) {
        const gap = node.querySelector('.gap');

        return [node.dataset.u, { node: node, text: node.textContent, say: (gap || doc).dataset.say, look: gap ? gap.className : 'gap miss' }];
    }));

    function hide(text) { return text.replace(/\.{32}(?=\.(?!\.))|\.{8,}/g, function (dots) { return HIDDEN.repeat(dots.length); }); }

    /* المقتبس بالعبارة التي يراها القارئ. */
    function quoted(unit, a, b) { return unit.text.slice(a, b).replace(/\u2060+/g, unit.say); }

    /* قطعة من النص، ولكل خانة فيها عبارة واحدة وإن قسمتها ملاحظة. */
    function pieces(unit, start, end) {
        return (unit.text.slice(start, end).match(/\u2060+|[^\u2060]+/g) || []).map(function (part, i) {
            if (part[0] !== HIDDEN) { return document.createTextNode(part); }
            const gap = document.createElement('span');
            gap.className = unit.look;
            gap.dataset.say = i === 0 && start > 0 && unit.text[start - 1] === HIDDEN ? '' : unit.say;
            gap.textContent = part;

            return gap;
        });
    }

    function toPoints(text, offset) { return Array.from(text.slice(0, offset)).length; }

    function toOffset(text, points) { return Array.from(text).slice(0, points).join('').length; }

    /* موضع طرف التحديد داخل الوحدة، أو الاحتياط إن كان الطرف خارجها. */
    function offsetIn(node, container, offset, outside) {
        if (!node.contains(container)) { return outside; }
        const range = document.createRange();
        range.selectNodeContents(node);
        range.setEnd(container, offset);

        return range.toString().length;
    }

    function segment(id, range) {
        const unit = units.get(id);
        const text = unit.text;
        let a = offsetIn(unit.node, range.startContainer, range.startOffset, 0);
        let b = offsetIn(unit.node, range.endContainer, range.endOffset, text.length);
        while (a < b && /\s/.test(text[a])) { a++; }
        while (b > a && /\s/.test(text[b - 1])) { b--; }
        while (b > a && a > 0 && text[a] === HIDDEN && text[a - 1] === HIDDEN) { a--; }
        while (b > a && text[b] === HIDDEN && text[b - 1] === HIDDEN) { b++; }

        return b > a ? { u: id, a: toPoints(text, a), b: toPoints(text, b), q: quoted(unit, a, b) } : null;
    }

    function selected() {
        const selection = window.getSelection();
        if (!selection.rangeCount || selection.isCollapsed) { return null; }
        const range = selection.getRangeAt(0);
        if (!doc.contains(range.startContainer) && !doc.contains(range.endContainer)) { return null; }
        const found = Array.from(units.keys())
            .filter(function (id) { return range.intersectsNode(units.get(id).node); })
            .map(function (id) { return segment(id, range); })
            .filter(Boolean);

        return found.length ? found : null;
    }

    function whole(id) {
        const unit = units.get(id);

        return [{ u: id, a: 0, b: Array.from(unit.text).length, q: quoted(unit, 0, unit.text.length) }];
    }

    /* ملاحظات على النص نفسه قد تتقاطع، فيُقسَّم النص عند كل بداية ونهاية. */
    function paintUnit(unit, spots) {
        const cuts = Array.from(new Set([0, unit.text.length].concat(spots.flatMap(function (spot) { return [spot.a, spot.b]; }))))
            .sort(function (x, y) { return x - y; });
        const parts = cuts.slice(1).flatMap(function (end, i) {
            const start = cuts[i];
            const over = spots.filter(function (spot) { return spot.a <= start && spot.b >= end; });
            const text = pieces(unit, start, end);
            if (!over.length) { return text; }
            const mark = document.createElement('mark');
            mark.dataset.note = over[over.length - 1].id;
            over.forEach(function (spot) { mark.classList.add.apply(mark.classList, spot.classes); });
            mark.append.apply(mark, text);

            return mark;
        });
        unit.node.replaceChildren.apply(unit.node, parts);
    }

    /* marks: [{id, classes, segments}] */
    function paint(marks) {
        const spots = new Map();
        marks.forEach(function (mark) {
            mark.segments.forEach(function (part) {
                const unit = units.get(part.u);
                if (!unit || part.b <= part.a) { return; }
                const spot = { id: mark.id, classes: mark.classes, a: toOffset(unit.text, part.a), b: toOffset(unit.text, part.b) };
                spots.set(part.u, (spots.get(part.u) || []).concat(spot));
            });
        });
        units.forEach(function (unit, id) {
            if (spots.has(id)) { paintUnit(unit, spots.get(id)); return; }
            if (unit.node.querySelector('mark')) { paintUnit(unit, []); }
        });
    }

    function rewrite(changed) {
        Object.keys(changed || {}).forEach(function (id) {
            const unit = units.get(id);
            if (!unit) { return; }
            unit.text = hide(changed[id]);
            paintUnit(unit, []);
        });
    }

    /* «المادة 9، البند 9.2» */
    function place(segments, texts) {
        const unit = segments.length ? units.get(segments[0].u) : null;
        if (!unit) { return ''; }
        const name = unit.node.closest('[data-part]').dataset.place;
        const number = unit.node.dataset.clause;
        const row = unit.node.dataset.row;
        if (number) { return texts.clause.replace(':place', name).replace(':number', number); }

        return row ? texts.row.replace(':place', name).replace(':number', row) : name;
    }

    window.Contract.text = { doc: doc, selected: selected, whole: whole, paint: paint, rewrite: rewrite, place: place };
})();
