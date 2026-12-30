/* الجولة التعريفية. كل خطوة تقيس عنصرها وقت العرض. وما لا عنصر له في الصفحة لا خطوة له. */
(function () {
    'use strict';

    var dialog = document.querySelector('.tour');
    if (!dialog || !dialog.showModal) { return; }

    var GAP = 16;
    var EDGE = 12;
    var spot = dialog.querySelector('.tour-spot');
    var side = document.getElementById('side');
    var narrow = window.matchMedia('(max-width: 1023px)');
    var cards = [];
    var at = 0;
    var back = null;

    function target(card) {
        return card.dataset.target ? document.querySelector('[data-tour="' + card.dataset.target + '"]') : null;
    }

    /* في الجوال القائمة مخفية، فتُفتح لخطواتها وحدها. */
    function reveal(element) {
        side.classList.toggle('shown', narrow.matches && element !== null && side.contains(element));
        if (element) { element.scrollIntoView({ block: 'center', inline: 'nearest' }); }
    }

    function between(value, low, high) { return Math.max(low, Math.min(value, Math.max(low, high))); }

    /* البطاقة تحت العنصر، وإلا فوقه، وإلا بجانبه حيث المساحة أوسع. */
    function place(card, box) {
        var width = card.offsetWidth, height = card.offsetHeight;
        var screenWidth = document.documentElement.clientWidth, screenHeight = window.innerHeight;
        var x = between(box.left + box.width / 2 - width / 2, EDGE, screenWidth - width - EDGE);
        var y = between(box.top + box.height / 2 - height / 2, EDGE, screenHeight - height - EDGE);
        var beside = Math.max(box.left, screenWidth - box.right) >= width + GAP + EDGE;

        if (beside && box.width < screenWidth / 2) {
            var before = box.left > screenWidth - box.right;
            return { x: before ? box.left - GAP - width : box.right + GAP, y: y, arrow: before ? 'right' : 'left' };
        }
        if (box.bottom + GAP + height + EDGE <= screenHeight) { return { x: x, y: box.bottom + GAP, arrow: 'top' }; }
        if (box.top - GAP - height >= EDGE) { return { x: x, y: box.top - GAP - height, arrow: 'bottom' }; }

        return { x: x, y: screenHeight - height - EDGE, arrow: '' };
    }

    function point(card, spotBox, where) {
        var arrow = card.querySelector('.tour-arrow');
        var upright = where.arrow === 'top' || where.arrow === 'bottom';
        card.dataset.arrow = where.arrow;
        arrow.style.left = upright ? between(spotBox.left + spotBox.width / 2 - where.x, 24, card.offsetWidth - 24) + 'px' : '';
        arrow.style.top = where.arrow && !upright ? between(spotBox.top + spotBox.height / 2 - where.y, 24, card.offsetHeight - 24) + 'px' : '';
    }

    function measure() {
        var card = cards[at];
        if (!dialog.open || !card) { return; }
        var element = target(card);
        var box = element && element.getBoundingClientRect();
        dialog.classList.toggle('plain', !box);

        if (!box) {
            card.dataset.arrow = '';
            card.style.left = (document.documentElement.clientWidth - card.offsetWidth) / 2 + 'px';
            card.style.top = (window.innerHeight - card.offsetHeight) / 2 + 'px';
            return;
        }

        ['left', 'top', 'width', 'height'].forEach(function (edge, index) {
            spot.style[edge] = box[edge] + (index < 2 ? -6 : 12) + 'px';
        });
        var where = place(card, box);
        card.style.left = where.x + 'px';
        card.style.top = where.y + 'px';
        point(card, box, where);
    }

    function show(index) {
        at = index;
        cards.forEach(function (card, position) { card.hidden = position !== at; });
        reveal(target(cards[at]));
        measure();
        cards[at].focus({ preventScroll: true });
    }

    /* رقم الخطوة ونقاطها، بعدد ما ظهر عنصره في هذه الصفحة. */
    function prepare() {
        cards = Array.prototype.filter.call(dialog.querySelectorAll('.tour-card'), function (card) {
            return !card.dataset.target || target(card);
        });
        cards.forEach(function (card, position) {
            var count = card.querySelector('.tour-count');
            var dots = card.querySelector('.tour-dots');
            var last = position === cards.length - 1;
            count.textContent = count.dataset.text.replace(':current', position + 1).replace(':total', cards.length);
            dots.replaceChildren.apply(dots, cards.map(function (_, dot) {
                var mark = document.createElement('i');
                mark.classList.toggle('on', dot === position);
                return mark;
            }));
            card.querySelector('[data-do=back]').hidden = position === 0;
            card.querySelector('[data-skip]').hidden = last;
            card.querySelector('[data-next]').hidden = last;
            card.querySelector('[data-finish]').hidden = !last;
            card.querySelector('[data-do=next] .icon').classList.toggle('gone', last);
        });
    }

    function start() {
        document.querySelectorAll('details.me, details.bell').forEach(function (menu) { menu.open = false; });
        if (side.matches(':popover-open')) { side.hidePopover(); }
        prepare();
        dialog.showModal();
        show(0);
    }

    function save() {
        fetch(dialog.dataset.url, {
            method: 'POST', keepalive: true, body: JSON.stringify({ name: dialog.dataset.tourName }),
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        }).catch(function () {});
    }

    dialog.addEventListener('click', function (event) {
        var button = event.target.closest('[data-do]');
        if (!button) { return; }
        var next = at + (button.dataset.do === 'back' ? -1 : 1);
        if (button.dataset.do === 'end' || next >= cards.length) { dialog.close(); return; }
        show(next);
    });

    // زر الخروج في لوحة المفاتيح يغلقها أيضًا، فالحفظ هنا لكل طرق الإغلاق.
    dialog.addEventListener('close', function () {
        side.classList.remove('shown');
        window.scrollTo(0, 0);
        save();
        // القائمة التي طُلبت منها الجولة أُغلقت، فيعود التركيز إلى زرها.
        if (back) { back.focus(); back = null; }
    });
    window.addEventListener('resize', measure);
    document.querySelectorAll('[data-tour-replay]').forEach(function (link) {
        link.addEventListener('click', function (event) { event.preventDefault(); back = document.querySelector('details.me summary'); start(); });
    });

    if (dialog.hasAttribute('data-start')) {
        // إعادة تحميل الصفحة لا تعيد الجولة المطلوبة من الرابط.
        if (location.search.indexOf('tour=1') !== -1) { history.replaceState(history.state, '', location.pathname); }
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(start);
    }
})();
