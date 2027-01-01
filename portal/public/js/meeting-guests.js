/* دعوة أشخاص من الفريق في صفحة حجز الموعد: «دعوة شخص» تفتح الخانات، و«إضافة» تضعه في القائمة، ثم يظهر «دعوة شخص آخر». الصفحة تعمل بلا هذا الملف، والخادم هو من يتحقق من البيانات. */
(function () {
    'use strict';

    function hidden(name, value) {
        var input = document.createElement('input');

        input.type = 'hidden';
        input.setAttribute('form', 'booking-form');
        input.name = name;
        input.value = value;

        return input;
    }

    function start(root) {
        var list = root.querySelector('[data-list]');
        var add = root.querySelector('[data-add]');
        var max = parseInt(root.getAttribute('data-max'), 10);

        if (!list || !add) { return; }

        var name = add.querySelector('[data-field="name"]');
        var email = add.querySelector('[data-field="email"]');
        var note = add.querySelector('[data-note]');
        var confirm = add.querySelector('[data-confirm]');
        var label = add.querySelector('[data-label]');
        var icon = add.querySelector('summary svg');

        confirm.hidden = false;
        root.querySelectorAll('[data-remove]').forEach(function (button) { button.hidden = false; });

        function rows() { return list.querySelectorAll('[data-row]'); }

        function freeIndex() {
            var used = Array.prototype.map.call(rows(), function (row) { return parseInt(row.getAttribute('data-row'), 10); });
            var i;

            for (i = 0; i < max; i += 1) {
                if (used.indexOf(i) === -1) { return i; }
            }

            return -1;
        }

        function refresh() {
            var next = freeIndex();

            add.hidden = next === -1;
            label.textContent = rows().length ? label.getAttribute('data-more') : label.getAttribute('data-first');

            if (next !== -1) {
                name.name = 'guests[' + next + '][name]';
                email.name = 'guests[' + next + '][email]';
            }
        }

        function problem(message) {
            note.textContent = message;
            note.hidden = false;
        }

        function remove(row) {
            row.remove();
            refresh();
        }

        confirm.addEventListener('click', function () {
            var who = name.value.trim();
            var mail = email.value.trim();
            var index = freeIndex();

            if (who === '' || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) {
                problem(root.getAttribute('data-incomplete'));
                (who === '' ? name : email).focus();

                return;
            }

            var row = root.querySelector('[data-template]').content.firstElementChild.cloneNode(true);
            var button = row.querySelector('[data-remove]');

            row.setAttribute('data-row', index);
            row.querySelector('strong').textContent = who;
            row.querySelector('[dir]').textContent = mail.toLowerCase();
            button.setAttribute('aria-label', root.getAttribute('data-remove-label').replace(':name', who));
            button.addEventListener('click', function () { remove(row); });
            row.appendChild(hidden('guests[' + index + '][name]', who));
            row.appendChild(hidden('guests[' + index + '][email]', mail.toLowerCase()));
            list.appendChild(row);

            name.value = '';
            email.value = '';
            note.hidden = true;
            add.open = false;
            refresh();
        });

        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-remove]');

            if (button) { remove(button.closest('[data-row]')); }
        });

        add.addEventListener('toggle', function () {
            note.hidden = true;

            if (add.open) { name.focus(); }
        });

        if (icon) { icon.setAttribute('aria-hidden', 'true'); }
        refresh();
    }

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.querySelector('[data-guests]');

        if (root) { start(root); }
    });
}());
