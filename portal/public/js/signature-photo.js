/* رفع صورة التوقيع: اختيارها أو إفلاتها، ثم عرضها كما تظهر في العقد. تبقى في التبويب حتى يكتمل التوقيع. */
(function () {
    'use strict';

    const MAX_BYTES = 10 * 1024 * 1024;
    const TYPES = ['image/png', 'image/jpeg', 'image/webp'];
    const DATA = 'data:image/png;base64,';
    /* الحدود نفسها في الخادم (SignatureImage)، فلا تُقبل هنا صورة يرفضها عند الإرسال. */
    const LIMITS = { width: 40, height: 10, length: 400000, visible: 128, light: 150, ink: [0.002, 0.6] };

    const { show, kept, inkOf } = window.Contract;

    function parts(form, key) {
        const area = form.querySelector('[data-photo]');
        const find = function (name) { return area.querySelector(name); };

        return {
            key: key, area: area, box: find('[data-photo-box]'), drop: find('.drop'), input: find('[data-photo-file]'), name: find('[data-photo-name]'),
            remove: find('[data-photo-remove]'), image: find('[data-photo-image]'), field: form.querySelector('[name=image]'),
            error: form.querySelector('[data-sign-error]'), turn: 0, busy: false,
        };
    }

    function put(ui, value) {
        const text = value ? ui.area.dataset.replace : ui.area.dataset.choose;
        ui.busy = false;
        ui.field.value = value || '';
        ui.box.hidden = ui.remove.hidden = !value;
        ui.drop.classList.remove('bad');
        ui.name.textContent = text;
        ui.input.setAttribute('aria-label', text);
        if (value) { ui.image.src = DATA + value; } else { ui.image.removeAttribute('src'); }
        if (value) { kept.set(ui.key, value); } else { kept.drop(ui.key); }
    }

    /* تبقى الصورة السابقة إن وُجدت، ويظهر سبب رفض الجديدة. */
    function refuse(ui, text) {
        put(ui, ui.field.value);
        ui.drop.classList.add('bad');
        show(ui.error, text);
    }

    /* الخط الرفيع في صورة كبيرة يبهت بعد تصغيرها، فيُقاس الحبر في الصورة التي تُرسل. */
    function inked(canvas) {
        const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
        const size = pixels.length / 4;
        let ink = 0;
        let dark = 0;
        for (let i = 0; i < pixels.length; i += 4) {
            if (pixels[i + 3] < LIMITS.visible) { continue; }
            ink++;
            if (pixels[i] * 0.3 + pixels[i + 1] * 0.59 + pixels[i + 2] * 0.11 < LIMITS.light) { dark++; }
        }

        return dark / size >= LIMITS.ink[0] && ink / size <= LIMITS.ink[1];
    }

    function encoded(canvas) {
        if (canvas.width < LIMITS.width || canvas.height < LIMITS.height || !inked(canvas)) { return null; }
        const value = canvas.toDataURL('image/png').slice(DATA.length);

        return value.length > LIMITS.length ? null : value;
    }

    async function take(ui, file) {
        const mine = ++ui.turn;
        ui.input.value = '';
        show(ui.error, '');
        if (!TYPES.includes(file.type) || file.size > MAX_BYTES) { refuse(ui, ui.area.dataset.file); return; }
        ui.busy = true;
        ui.name.textContent = ui.area.dataset.busy;
        // يظهر النص قبل بدء المعالجة.
        await new Promise(function (done) { setTimeout(done, 30); });
        const canvas = await inkOf(file).catch(function () { return undefined; });
        // اختيرت صورة أخرى قبل اكتمال هذه.
        if (mine !== ui.turn) { return; }
        const value = canvas ? encoded(canvas) : null;
        if (!value) { refuse(ui, canvas === undefined ? ui.area.dataset.file : ui.area.dataset.unclear); return; }
        put(ui, value);
    }

    function listen(ui) {
        ui.input.addEventListener('change', function () { if (ui.input.files[0]) { take(ui, ui.input.files[0]); } });
        ui.remove.addEventListener('click', function () { ui.turn++; put(ui, ''); show(ui.error, ''); ui.input.focus(); });
        ['dragenter', 'dragover'].forEach(function (type) {
            ui.area.addEventListener(type, function (event) { event.preventDefault(); ui.drop.classList.add('over'); });
        });
        ui.area.addEventListener('dragleave', function () { ui.drop.classList.remove('over'); });
        ui.area.addEventListener('drop', function (event) {
            event.preventDefault();
            ui.drop.classList.remove('over');
            if (event.dataTransfer.files.length === 1) { take(ui, event.dataTransfer.files[0]); }
        });
    }

    /* يرجع ما يمنع الإرسال: لم تُختر صورة، أو صورة تُعالج الآن فلا تُرسل سابقتها مكانها. */
    window.Contract.signaturePhoto = function (form, key) {
        const ui = parts(form, key);
        listen(ui);
        put(ui, kept.get(key));

        const missing = function () {
            if (ui.busy) { return ui.area.dataset.busy; }

            return ui.field.value ? '' : ui.error.dataset.emptyPhoto;
        };

        return { missing: missing, area: ui.area };
    };
})();
