/* تفاعل بطاقات المشروع: السحب والإفلات، وتصفية المخرجات، وفتح المراحل، ونمو أشرطة النسبة. الصفحة تعمل كاملة بلا هذا الملف. */
(function () {
    'use strict';

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    /* السحب فوق الحقل وإفلات الملف فيه. take يتسلّم الملفات. */
    function dropping(box, take) {
        var depth = 0;

        function over(on) {
            depth = Math.max(0, depth + (on ? 1 : -1));
            box.classList.toggle('over', depth > 0);
        }

        box.addEventListener('dragenter', function () { over(true); });
        box.addEventListener('dragleave', function () { over(false); });
        box.addEventListener('dragover', function (event) { event.preventDefault(); });
        box.addEventListener('drop', function (event) {
            event.preventDefault();
            depth = 0;
            box.classList.remove('over');
            if (event.dataTransfer.files.length) { take(event.dataTransfer.files); }
        });
    }

    /* سبب رفض الملف قبل رفعه، أو نص فارغ. والخادم يتحقق بعده. */
    function problem(box, input, file) {
        var dot = file.name.lastIndexOf('.');
        var ending = dot < 0 ? '' : file.name.slice(dot).toLowerCase();
        if (input.accept.split(',').indexOf(ending) < 0) { return box.dataset.type; }
        return file.size > Number(box.dataset.max) ? box.dataset.big : '';
    }

    function zone(box) {
        var input = box.querySelector('input');
        var name = box.querySelector('[data-zone-name]');
        var hint = box.querySelector('[data-zone-hint]');
        var error = box.querySelector('[data-zone-error]');
        var label = name.textContent;

        function show(reason) {
            var file = input.files[0];
            var wrong = reason || (file ? problem(box, input, file) : '');
            if (wrong) { input.value = ''; file = null; }
            error.textContent = wrong;
            error.hidden = !wrong;
            box.classList.toggle('full', !!file);
            hint.hidden = !!file;
            name.textContent = file ? file.name : label;
        }

        input.addEventListener('change', function () { show(''); });
        // الحقل لملف واحد، والمتصفح يقبل إفلات أكثر من ملف فيه.
        dropping(box, function (files) {
            if (files.length === 1) { input.files = files; }
            show(files.length === 1 ? '' : box.dataset.one);
        });
        show('');
    }

    function filter(bar) {
        var buttons = all('button', bar);
        bar.hidden = buttons.length < 3;
        bar.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button) { return; }
            buttons.forEach(function (other) { other.setAttribute('aria-pressed', String(other === button)); });
            all('[data-group]').forEach(function (group) {
                var left = all('[data-state]', group).filter(function (item) {
                    item.hidden = button.dataset.show !== '' && item.dataset.state !== button.dataset.show;
                    return !item.hidden;
                });
                group.hidden = left.length === 0;
            });
        });
    }

    function phases(bar) {
        bar.hidden = false;
        bar.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button) { return; }
            all('.phase').forEach(function (phase) { phase.open = button.dataset.all === 'open'; });
        });
    }

    function grow(meter) {
        var value = meter.value;
        if (!value || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
        meter.value = 0;
        meter.classList.add('grow');
        requestAnimationFrame(function () {
            requestAnimationFrame(function () { meter.value = value; });
        });
    }

    all('[data-zone]').forEach(zone);
    all('[data-filter]').forEach(filter);
    all('[data-open-all]').forEach(phases);
    all('.bar-line').forEach(grow);
})();
