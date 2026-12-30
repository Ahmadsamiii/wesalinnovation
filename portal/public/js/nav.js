/* القائمة الجانبية: الطي المحفوظ قبل أول رسم للصفحة، ثم زر الطي والفتح على الجوال. */
(function () {
    'use strict';
    var KEY = 'portal.side';
    var root = document.documentElement;

    function stored() {
        try { return localStorage.getItem(KEY); } catch (error) { return null; }
    }

    if (stored() === 'folded') { root.classList.add('folded'); }

    function folding(button) {
        var texts = [button.getAttribute('aria-label'), button.dataset.unfold];

        function name() {
            var folded = root.classList.contains('folded');
            button.setAttribute('aria-expanded', String(!folded));
            button.setAttribute('aria-label', texts[folded ? 1 : 0]);
        }

        button.hidden = false;
        name();
        button.addEventListener('click', function () {
            root.classList.add('folding');
            var folded = root.classList.toggle('folded');
            try { localStorage.setItem(KEY, folded ? 'folded' : 'open'); } catch (error) { /* الطي لهذه الصفحة وحدها. */ }
            name();
            setTimeout(function () { root.classList.remove('folding'); }, 320);
        });
    }

    /* المظهر يتبدل في الصفحة المفتوحة نفسها، فلا يضيع ما كُتب فيها. وإن تعذر حفظه يُفتح الرابط. */
    function theming(link) {
        link.addEventListener('click', function (event) {
            if (event.ctrlKey || event.metaKey || event.shiftKey) { return; }
            event.preventDefault();
            fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (reply) {
                if (reply.status !== 204) { throw new Error(); }
                // من انتقل إلى حقل يكتب فيه لا يُنزع منه المؤشر.
                var here = document.activeElement === link;
                root.dataset.theme = link.dataset.themeTo;
                if (!here) { return; }
                document.querySelector('[data-theme-to]:not([data-theme-to=' + link.dataset.themeTo + '])').focus({ preventScroll: true });
            }).catch(function () { location.assign(link.href); });
        });
    }

    /* متصفح لا يعرف popover: القائمة تُفتح بصنف. */
    function older(side) {
        document.querySelectorAll('[popovertarget=side]').forEach(function (button) {
            button.addEventListener('click', function () { side.classList.toggle('shown'); });
        });
        document.addEventListener('click', function (event) {
            if (!side.contains(event.target) && !event.target.closest('[popovertarget=side]')) { side.classList.remove('shown'); }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { side.classList.remove('shown'); }
        });
    }

    function drawer(side) {
        if (typeof side.showPopover !== 'function') { older(side); return; }
        // الصفحة خلف القائمة لا تتحرك معها، والمؤشر يبدأ من القائمة.
        side.addEventListener('toggle', function (event) {
            var open = event.newState === 'open';
            root.classList.toggle('drawer', open);
            if (open) { side.querySelector('[aria-current], a').focus({ preventScroll: true }); }
        });
        // الانتقال إلى شاشة أوسع والقائمة مفتوحة.
        window.matchMedia('(min-width: 1024px)').addEventListener('change', function (media) {
            if (media.matches && side.matches(':popover-open')) { side.hidePopover(); }
        });
        // الرجوع إلى الصفحة من ذاكرة المتصفح.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted && side.matches(':popover-open')) { side.hidePopover(); }
        });
    }

    /* البند الحالي ظاهر داخل القائمة الطويلة من غير تمرير. */
    function reveal(nav) {
        var item = nav.querySelector('[aria-current]');
        if (!item || nav.scrollHeight <= nav.clientHeight) { return; }
        nav.scrollTop = item.offsetTop - nav.clientHeight / 2;
    }

    /* المطوية على شاشة قصيرة: تُمرَّر، وأسماء البنود من المتصفح لأن التمرير يقص ما يخرج عنها. */
    function fit(side, nav) {
        function measure() {
            side.classList.remove('long');
            side.classList.toggle('long', root.classList.contains('folded') && nav.scrollHeight > nav.clientHeight + 1);
        }

        nav.querySelectorAll('[data-tip]').forEach(function (item) {
            item.addEventListener('mouseenter', function () {
                if (side.classList.contains('long')) { item.title = item.dataset.tip; } else { item.removeAttribute('title'); }
            });
        });
        window.addEventListener('resize', measure);
        new MutationObserver(measure).observe(root, { attributes: true, attributeFilter: ['class'] });
        measure();
    }

    document.addEventListener('DOMContentLoaded', function () {
        var side = document.getElementById('side');
        folding(side.querySelector('.side-fold'));
        drawer(side);
        fit(side, document.getElementById('side-nav'));
        document.querySelectorAll('[data-theme-to]').forEach(theming);
        reveal(document.getElementById('side-nav'));
    });
})();
