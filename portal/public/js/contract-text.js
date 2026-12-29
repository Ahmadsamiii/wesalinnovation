/*
 * نص العقد: وحداته (بند، أو فقرة، أو خلية، أو عنوان)، وتحويل ما حدده القارئ إلى مواضع،
 * وتظليل المواضع. المواضع في الخادم بعدد الأحرف، وفي المتصفح بوحدات UTF-16.
 */
(function () {
    'use strict';

    const doc = document.getElementById('doc');
    const units = new Map(window.Contract.all('[data-u]', doc).map(function (node) {
        return [node.dataset.u, { node: node, text: node.textContent }];
    }));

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

        return b > a ? { u: id, a: toPoints(text, a), b: toPoints(text, b), q: text.slice(a, b) } : null;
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
        const text = units.get(id).text;

        return [{ u: id, a: 0, b: Array.from(text).length, q: text }];
    }

    /* ملاحظات على النص نفسه قد تتقاطع، فيُقسَّم النص عند كل بداية ونهاية. */
    function paintUnit(unit, spots) {
        const cuts = Array.from(new Set([0, unit.text.length].concat(spots.flatMap(function (spot) { return [spot.a, spot.b]; }))))
            .sort(function (x, y) { return x - y; });
        const pieces = cuts.slice(1).map(function (end, i) {
            const start = cuts[i];
            const over = spots.filter(function (spot) { return spot.a <= start && spot.b >= end; });
            const text = document.createTextNode(unit.text.slice(start, end));
            if (!over.length) { return text; }
            const mark = document.createElement('mark');
            mark.dataset.note = over[over.length - 1].id;
            over.forEach(function (spot) { mark.classList.add.apply(mark.classList, spot.classes); });
            mark.append(text);

            return mark;
        });
        unit.node.replaceChildren.apply(unit.node, pieces);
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
            if (unit.node.querySelector('mark')) { unit.node.textContent = unit.text; }
        });
    }

    function rewrite(changed) {
        Object.keys(changed || {}).forEach(function (id) {
            const unit = units.get(id);
            if (!unit) { return; }
            unit.text = changed[id];
            unit.node.textContent = changed[id];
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
