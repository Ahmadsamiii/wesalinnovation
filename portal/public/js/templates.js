/* «قوالب الرسائل»: نوافذ التأكيد، والبحث أثناء الكتابة، والمفاتيح بلا إعادة تحميل. الصفحة تعمل كاملة بلا هذا الملف. */
(function () {
    'use strict';

    var last = 0;

    /* نافذة التأكيد فوق الصفحة: التنقل داخلها وحدها، والإغلاق يعيد التركيز إلى زرها. */
    function asks() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest('button[popovertarget]');
            var box = button && document.getElementById(button.getAttribute('popovertarget'));
            if (!box || !box.classList.contains('ask-box')) { return; }
            event.preventDefault();
            if (box.open) { box.close(); } else { box.showModal(); }
        });
    }

    function list() { return document.getElementById('list'); }

    /* ما طواه المستخدم يبقى مطويًا، والحقل الذي يُكتب فيه لا يُستبدل فلا تنقطع الكتابة، والتركيز يبقى في مكانه. */
    function replace(html) {
        var page = new DOMParser().parseFromString(html, 'text/html');
        var active = document.activeElement;
        var holder = active.closest('[data-live] [id]');
        if (!page.getElementById('list')) { return false; }

        list().querySelectorAll('details:not([open])').forEach(function (group) {
            var same = page.getElementById(group.id);
            if (same) { same.open = false; }
        });
        document.querySelectorAll('[data-live]').forEach(function (part) {
            var fresh = page.getElementById(part.id);
            if (part.id === 'hits') {
                part.className = fresh.className;
                part.textContent = fresh.textContent;
            } else if (active.id !== 'seek-q' || !part.contains(active)) { part.replaceWith(document.adoptNode(fresh)); }
        });
        focus(holder && document.getElementById(holder.id));
        return true;
    }

    function focus(place) {
        if (!place || place.contains(document.activeElement)) { return; }
        (place.matches('a,select,input') ? place : place.querySelector('.sw,summary') || place).focus({ preventScroll: true });
    }

    /* الطلب الأحدث وحده يغيّر الصفحة. وما تعذّر يُفتح بالطريقة المعتادة. */
    function load(url, options, otherwise) {
        var turn = last += 1;
        list().setAttribute('aria-busy', 'true');

        return fetch(url, options).then(function (response) {
            if (!response.ok) { throw new Error(String(response.status)); }
            return response.text();
        }).then(function (html) {
            if (turn === last && !replace(html)) { throw new Error('page'); }
        }).catch(function () { if (turn === last) { otherwise(); } });
    }

    function visit(url) {
        load(url, {}, function () { location.assign(url); }).then(function () { history.replaceState(null, '', url); });
    }

    function sought(form) {
        var query = new URLSearchParams(new FormData(form));
        Array.from(query.entries()).forEach(function (pair) { if (!pair[1].trim()) { query.delete(pair[0]); } });
        return form.action + (query.size ? '?' + query : '');
    }

    function seeking() {
        var wait;

        document.addEventListener('input', function (event) {
            var form = event.target.closest('#seek');
            if (!form) { return; }
            clearTimeout(wait);
            wait = setTimeout(function () { visit(sought(form)); }, event.target.id === 'seek-q' ? 300 : 0);
        });
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (form.matches('#seek')) {
                event.preventDefault();
                clearTimeout(wait);
                visit(sought(form));
            } else if (form.matches('[data-toggle]')) {
                event.preventDefault();
                load(form.action, { method: 'POST', body: new FormData(form) }, function () { form.submit(); });
            }
        });
        document.addEventListener('click', function (event) {
            var link = event.target.closest('#who .chip-button, [data-more]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
            event.preventDefault();
            visit(link.href);
        });
    }

    asks();
    if (list()) { seeking(); }
}());
