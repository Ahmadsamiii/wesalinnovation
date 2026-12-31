/*
 * نموذج عقد الخدمات: إضافة الصفوف وحذفها، والمجموع، وتوزيع القيمة على الدفعات، وتبديل النصوص المقترحة
 * حين تتغير لغة العقد أو مدته أو شمول الدعم. ما كتبه المستخدم لا يتغير. والنموذج يُحفظ كاملًا بلا هذا الملف.
 */
(function () {
    'use strict';

    const { all, once } = window.Contract;
    const form = document.getElementById('engagement-form');
    const data = JSON.parse(document.getElementById('engagement-proposals').textContent);
    const WORDS = ['service', 'given', 'excluded', 'datakinds', 'datasubjects', 'aitools'];
    const CELLS = { deliverables: ['name', 'due', 'criteria'], payments: ['name', 'due'] };
    const value = form.elements.value;
    const table = function (name) { return form.querySelector('[data-table="' + name + '"]'); };
    const rowsOf = function (name) { return all('[data-rows] > [data-row]', table(name)); };
    const cell = function (row, name) { return row.querySelector('[name$="[' + name + ']"]'); };
    const latin = function (text) { return text.replace(/[٠-٩]/g, function (digit) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(digit); }); };
    const whole = function (name, before) { return parseInt(latin(form.elements[name].value), 10) || before; };

    /* المبالغ بالهللات حتى لا يضيع كسر. الفارغ null، وما ليس مبلغًا NaN. */
    function halalas(field) {
        const text = latin(field.value).replace(/[\s,\u066C\u20C1\u200F]/g, '').replace('\u066B', '.');
        if (text === '') { return null; }

        return /^\d{1,8}(\.\d{1,2})?$/.test(text) ? Math.round(Number(text) * 100) : NaN;
    }

    function riyals(amount) { return amount % 100 ? (amount / 100).toFixed(2) : String(amount / 100); }

    const amounts = function () { return rowsOf('payments').map(function (row) { return cell(row, 'amount'); }); };
    const sum = function () { return amounts().reduce(function (total, field) { return total + (halalas(field) || 0); }, 0); };

    /* كسر التقريب في الدفعة الأخيرة، كما في الخادم. */
    function split(total) {
        const parts = data.shares.slice(0, -1).map(function (share) { return Math.round(total * share / 100); });

        return parts.concat(total - parts.reduce(function (a, b) { return a + b; }, 0));
    }

    /* مبالغ لم يعدّلها المستخدم: فارغة، أو على توزيع القيمة السابقة. */
    function untouchedAmounts() {
        const typed = amounts().map(halalas);
        if (typed.length !== data.shares.length) { return false; }

        return typed.every(function (amount) { return amount === null; }) || typed.join() === split(sum()).join();
    }

    const delivers = function () { return form.elements.support.value === 'no'; };

    function showTotal() {
        const total = sum();
        form.querySelector('[data-total]').textContent = (total / 100).toLocaleString('en-US', { minimumFractionDigits: total % 100 ? 2 : 0 });
    }

    /* القيمة هي مجموع الدفعات دائمًا. وعقد يشمل الدعم لا حقل فيه للقيمة. */
    function mirror() {
        value.value = delivers() && sum() ? riyals(sum()) : '';
        showTotal();
    }

    let free = untouchedAmounts();

    function spread() {
        const total = halalas(value);
        if (!free || Number.isNaN(total)) { return; }
        const parts = total ? split(total).map(riyals) : data.shares.map(function () { return ''; });
        amounts().forEach(function (field, index) { field.value = parts[index]; });
        showTotal();
    }

    /* قيمة لا تساوي مجموع مبالغ عدّلها المستخدم تعود إلى المجموع، ومعها السبب. */
    function settleValue() {
        const custom = delivers() && !free && (halalas(value) || 0) !== sum();
        form.querySelector('[data-value-note]').hidden = !custom;
        if (custom) { mirror(); }
    }

    /* المقترح لاختيارات بعينها، كما يبنيه EngagementDefaults. */
    function proposal(at) {
        const lines = data.lines[at.locale];
        const kind = at.months === null ? 'delivery' : 'support';

        return {
            words: Object.assign({}, lines, { given: lines.given.join('\n'), excluded: lines.excluded[kind].join('\n') }),
            terms: data.terms[at.locale][kind],
            deliverables: outputs(lines, at),
            payments: at.months === null ? lines.delivery_payments : quarters(lines, at.months),
        };
    }

    function outputs(lines, at) {
        const days = data.days.map(function (day) { return Math.max(1, Math.round(day * at.days / data.planned)); });

        return lines.deliverables.slice(0, at.months === null ? days.length : undefined).map(function (row, index) {
            return { name: row.name, due: row.due || lines.due_day.replace(':day', days[index]), criteria: row.criteria };
        });
    }

    function quarters(lines, months) {
        const rows = [lines.first_payment];
        for (let quarter = 1; quarter <= Math.ceil(months / 3); quarter++) {
            const fill = function (text) {
                // الترتيب داخل الجملة الإنجليزية بحرف صغير، كما يكتبه الخادم.
                return text.replace(':payment', lines.ordinals[quarter] || quarter + 1).replace(':quarter', String(lines.ordinals[quarter - 1] || quarter).toLowerCase());
            };
            rows.push({ name: fill(lines.support_payment.name), due: fill(lines.support_payment.due) });
        }

        return rows;
    }

    function state(before) {
        const months = delivers() ? null : whole('support_months', before.months || data.months);

        return { locale: form.elements.locale.value, months: months, days: whole('days', before.days) };
    }

    function swap(field, old, now) {
        if (old !== undefined && field.value.trim() === old) { field.value = now; }
    }

    /* الجدول الذي بقي على اقتراحه يُبنى من جديد، والمعدّل تُنقل نصوصه المقترحة وحدها إلى لغة العقد. */
    function renew(name, old, now, sameShape) {
        const rows = rowsOf(name);
        const kept = rows.length === old.length && rows.every(function (row, index) {
            return CELLS[name].every(function (key) { return cell(row, key).value.trim() === old[index][key]; });
        }) && (name !== 'payments' || free || amounts().every(function (field) { return halalas(field) === null; }));

        if (!sameShape && !kept) { return false; }
        if (sameShape) {
            rows.forEach(function (row, index) {
                CELLS[name].forEach(function (key) {
                    const same = function (line) { return line && line[key] === cell(row, key).value.trim(); };
                    const place = same(old[index]) ? index : old.findIndex(same);
                    if (place >= 0) { cell(row, key).value = now[place][key]; }
                });
            });

            return true;
        }
        rows.forEach(function (row) { row.remove(); });
        now.forEach(function (line) { add(name, line); });

        return true;
    }

    let current = state({ months: null, days: data.planned });
    let lastValue = '';

    function choose(event) {
        const was = current;
        const toggled = event.target.name === 'support';
        const typedValue = value.value;
        if (toggled && !delivers() && !form.elements.support_months.value) { form.elements.support_months.value = data.months; }
        current = state(was);
        const [old, now] = [proposal(was), proposal(current)];
        WORDS.forEach(function (word) { swap(form.elements[word], old.words[word], now.words[word]); });
        Object.keys(now.terms).forEach(function (term) { swap(form.elements['terms[' + term + ']'], old.terms[term], now.terms[term]); });
        const renewed = [
            renew('deliverables', old.deliverables, now.deliverables, delivers() === (was.months === null)),
            renew('payments', old.payments, now.payments, was.months === current.months),
        ].every(Boolean);
        free = untouchedAmounts();
        mirror();
        if (toggled) { follow(typedValue); }
        if (toggled || !renewed) { tell(renewed); }
    }

    /* مهام الدعم في الخطة تتبع السؤال. ومن عاد إلى التنفيذ وحده يجد القيمة التي كتبها قبله. */
    function follow(typedValue) {
        all('[name="tasks[]"]', form).forEach(function (box) {
            if (data.support_tasks.includes(Number(box.value))) { box.checked = !delivers(); }
        });
        all('[data-sheaf]', form).forEach(count);
        if (!delivers()) { lastValue = typedValue; }
        if (delivers() && free && !sum() && lastValue) { value.value = lastValue; spread(); }
    }

    /* ما تغير فوق السؤال في الصفحة لا يراه المستخدم، فيُقال له. */
    function tell(renewed) {
        const note = form.querySelector('[data-renewed]');
        note.hidden = false;
        note.querySelector('span').textContent = renewed ? note.dataset.all : note.dataset.some;
    }

    let next = all('[data-row]', form).length;

    function add(name, line) {
        const place = table(name);
        const row = place.querySelector('template').content.firstElementChild.cloneNode(true);
        const index = String(next++);
        all('[id], [name], [aria-describedby]', row).forEach(function (part) {
            ['id', 'name', 'aria-describedby'].forEach(function (key) {
                if (part.hasAttribute(key)) { part.setAttribute(key, part.getAttribute(key).replace('__i__', index)); }
            });
        });
        Object.keys(line || {}).forEach(function (key) { if (cell(row, key)) { cell(row, key).value = line[key]; } });
        place.querySelector('[data-rows]').append(row);
        number(place);

        return row;
    }

    function number(place) {
        all('[data-rows] > [data-row]', place).forEach(function (row, index) {
            row.querySelector('[data-number]').textContent = index + 1;
            row.querySelector('[data-remove]').hidden = false;
        });
    }

    function remove(button) {
        const row = button.closest('[data-row]');
        const place = row.closest('[data-table]');
        const near = row.nextElementSibling || row.previousElementSibling;
        row.remove();
        number(place);
        (near ? near.querySelector('[data-remove]') : place.querySelector('[data-add]')).focus();
        if (place.dataset.table === 'payments') { free = untouchedAmounts(); mirror(); }
    }

    /* عدد المختار من كل مرحلة، وزر يحدد مهامها كلها أو يلغي تحديدها. */
    function count(sheaf) {
        const boxes = all('[name="tasks[]"]', sheaf);
        const on = boxes.filter(function (box) { return box.checked; }).length;
        const chosen = sheaf.querySelector('[data-chosen]');
        const toggle = sheaf.querySelector('[data-toggle]');
        chosen.textContent = chosen.dataset.text.replace(':on', on).replace(':total', boxes.length);
        toggle.hidden = false;
        toggle.dataset.on = on === boxes.length ? '' : '1';
        toggle.querySelector('span').textContent = on === boxes.length ? toggle.dataset.none : toggle.dataset.every;
    }

    function click(event) {
        const button = event.target.closest('button[type=button]');
        if (!button) { return; }
        if (button.hasAttribute('data-remove')) { remove(button); }
        if (button.hasAttribute('data-add')) {
            const name = button.closest('[data-table]').dataset.table;
            add(name).querySelector('.input').focus();
            if (name === 'payments') { free = untouchedAmounts(); }
        }
        if (button.hasAttribute('data-toggle')) {
            const sheaf = button.closest('[data-sheaf]');
            all('[name="tasks[]"]', sheaf).forEach(function (box) { box.checked = !!button.dataset.on; });
            count(sheaf);
        }
        mark();
    }

    function typed(event) {
        const field = event.target;
        if (field === value) { spread(); }
        if (field.name.endsWith('[amount]')) { free = untouchedAmounts(); mirror(); }
        // التأكيد يخص الرقم الذي طوبق.
        if (field.name === 'id_number' || field.name === 'party') { form.elements.id_checked.checked = false; }
        mark();
    }

    function changed(event) {
        const field = event.target;
        if (['locale', 'support', 'support_months', 'days'].includes(field.name)) { choose(event); }
        if (field === value) { settleValue(); }
        if (field.name === 'tasks[]') { count(field.closest('[data-sheaf]')); }
        mark();
    }

    /* ما في النموذج الآن. ملف مختار تعديل أيضًا. */
    function snapshot() {
        return JSON.stringify(Array.from(new FormData(form)).map(function (pair) {
            return [pair[0], pair[1] instanceof File ? pair[1].name : pair[1]];
        }));
    }

    const saved = snapshot();
    const pending = function () { return form.hasAttribute('data-unsaved') || snapshot() !== saved; };

    function mark() {
        const note = form.querySelector('[data-unsaved-note]');
        const text = pending() ? note.dataset.text : '';
        if (note.textContent !== text) { note.textContent = text; }
    }

    const dialog = document.querySelector('[data-leave]');
    let left = false;
    let target = null;

    function leave(event) {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
        const here = link.getAttribute('href');
        if (here.startsWith('#')) { reveal(here.slice(1)); return; }
        if (link.closest('#proof-help') || !pending()) { return; }
        event.preventDefault();
        target = link.href;
        dialog.showModal();
    }

    function answer(event) {
        const button = event.target.closest('button');
        if (!button) { return; }
        dialog.close();
        if (button.hasAttribute('data-drop')) { left = true; location.href = target; }
    }

    /* حقل داخل قسم مطوي يُفتح قسمه، ويقف المؤشر فيه. */
    function reveal(id) {
        const place = document.getElementById(id);
        if (!place) { return; }
        const field = place.matches('input, textarea') ? place : place.querySelector('input:not([type=hidden]), textarea, button:not([hidden])') || place;
        const fold = field.closest('details');
        if (fold) { fold.open = true; }
        setTimeout(function () { field.focus({ preventScroll: true }); }, 0);
    }

    /* الحفظ يعيد فتح الصفحة، فيعود المستخدم إلى موضعه منها، أو إلى أول خطأ. */
    function settle() {
        const wrong = form.querySelector('[aria-invalid=true]');
        const place = window.Contract.kept.get('engagement.place');
        window.Contract.kept.drop('engagement.place');
        if (wrong) { reveal(wrong.id); wrong.scrollIntoView({ block: 'center' }); return; }
        if (place && Date.now() - place.at < 30000) { window.scrollTo(0, place.top); }
    }

    all('[data-add]', form).forEach(function (button) { button.hidden = false; });
    all('[data-table]', form).forEach(number);
    all('[data-sheaf]', form).forEach(count);
    form.addEventListener('click', click);
    form.addEventListener('input', typed);
    form.addEventListener('change', changed);
    form.addEventListener('submit', function (event) {
        left = true;
        // الإرسال يتوقف إن انقطع الاتصال، فيبقى التحذير.
        setTimeout(function () { if (event.defaultPrevented) { left = false; } }, 0);
        if (event.submitter && event.submitter.value === 'save') { window.Contract.kept.set('engagement.place', { at: Date.now(), top: window.scrollY }); }
    });
    // اسم الصف وموعده سطر واحد في العقد وإن التف في الشاشة.
    form.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && /\[(name|due)\]$/.test(event.target.name || '')) { event.preventDefault(); }
    });
    document.addEventListener('click', leave);
    dialog.addEventListener('click', answer);
    window.addEventListener('beforeunload', function (event) {
        const ending = window.Contract.expired || document.querySelector('.idle[open]');
        if (!left && !ending && pending()) { event.preventDefault(); }
    });
    window.addEventListener('pageshow', function () { left = false; });
    once(form);
    settle();
    mark();
})();
