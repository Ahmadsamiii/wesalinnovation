/* نموذج بيانات الجهة واختيار الصيغة: إظهار ما يلزم من الحقول، واختيار السند أو إفلاته. */
(function () {
    'use strict';

    const MAX_BYTES = 20 * 1024 * 1024;
    const ACCEPTED = /\.(pdf|png|jpe?g)$/i;

    function all(selector, root) {
        return Array.from((root || document).querySelectorAll(selector));
    }

    /* الحقل المخفي يُعطَّل فلا يمنع الإرسال ولا يصل إلى الخادم. */
    function toggle(element, visible) {
        element.hidden = !visible;
        all('input,select,textarea', element).forEach(function (field) { field.disabled = !visible; });
    }

    function samePerson(box) {
        function sync() {
            all('[data-signatory]').forEach(function (field) { toggle(field, !box.checked); });
            document.querySelector('[data-same-hint]').hidden = !box.checked;
        }
        box.addEventListener('change', sync);
        sync();
    }

    function dropArea(area) {
        const input = area.querySelector('input');
        const name = area.querySelector('[data-drop-name]');
        const error = document.querySelector('[data-drop-error]');
        const empty = name.textContent;

        function check() {
            const file = input.files[0];
            const problem = !file ? '' : !ACCEPTED.test(file.name) ? area.dataset.badType : file.size > MAX_BYTES ? area.dataset.tooBig : '';
            if (problem) { input.value = ''; }
            name.textContent = file && !problem ? file.name : empty;
            error.querySelector('span').textContent = problem;
            error.hidden = !problem;
            area.classList.toggle('bad', Boolean(problem));
        }

        input.addEventListener('change', check);
        ['dragenter', 'dragover'].forEach(function (type) {
            area.addEventListener(type, function (event) { event.preventDefault(); area.classList.add('over'); });
        });
        area.addEventListener('dragleave', function () { area.classList.remove('over'); });
        area.addEventListener('drop', function (event) {
            event.preventDefault();
            area.classList.remove('over');
            if (event.dataTransfer.files.length !== 1) { return; }
            input.files = event.dataTransfer.files;
            check();
        });
    }

    /* لكل صيغة بياناتها، فتظهر بيانات الصيغة المختارة وحدها. */
    function kindValues(radios) {
        function sync() {
            const picked = radios.find(function (radio) { return radio.checked; });
            all('[data-kinds]').forEach(function (row) { toggle(row, !picked || row.dataset.kinds.split(' ').includes(picked.value)); });
        }
        radios.forEach(function (radio) { radio.addEventListener('change', sync); });
        sync();
    }

    /* البيان الناقص يتغير وصفه فور كتابة قيمته. */
    function gap(cell) {
        const input = cell.closest('tr').querySelector('input');
        function sync() {
            const empty = input.value.trim() === '';
            cell.textContent = empty ? cell.dataset.gap : cell.dataset.full;
            cell.className = empty ? 'miss' : 'muted';
        }
        input.addEventListener('input', sync);
        sync();
    }

    all('[data-gap]').forEach(gap);
    all('[data-same]').forEach(samePerson);
    all('[data-drop]').forEach(dropArea);
    if (document.querySelector('[data-kind]')) { kindValues(all('[data-kind]')); }
})();
