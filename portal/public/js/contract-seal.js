/* ختم الجهة: معاينة الصورة قبل حفظها، وإعادة حفظها بمقاس يناسب ملف العقد. */
(function () {
    'use strict';

    const MAX_BYTES = 5 * 1024 * 1024;
    const MAX_SIDE = 1200;

    /* لوحة رسم بالصورة نفسها، مصغّرة إن زادت على ما يحتاجه الطبع. */
    async function draw(file) {
        const picture = await createImageBitmap(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(picture.width, picture.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(picture.width * scale));
        canvas.height = Math.max(1, Math.round(picture.height * scale));
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(picture, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function preview(canvas) {
        const picture = document.createElement('img');
        picture.src = canvas.toDataURL('image/png');
        picture.alt = '';
        return picture;
    }

    async function resave(input, canvas, name) {
        const blob = await new Promise(function (done) { canvas.toBlob(done, 'image/png'); });
        if (!blob) { return; }
        const files = new DataTransfer();
        files.items.add(new File([blob], name, { type: 'image/png' }));
        input.files = files.files;
    }

    /* إفلات صورة واحدة فوق الحقل. */
    function dropping(area, take) {
        ['dragenter', 'dragover'].forEach(function (type) {
            area.addEventListener(type, function (event) { event.preventDefault(); area.classList.add('over'); });
        });
        area.addEventListener('dragleave', function () { area.classList.remove('over'); });
        area.addEventListener('drop', function (event) {
            event.preventDefault();
            area.classList.remove('over');
            if (event.dataTransfer.files.length === 1) { take(event.dataTransfer.files); }
        });
    }

    function sealArea(area) {
        const input = area.querySelector('input');
        const name = area.querySelector('[data-seal-name]');
        const error = document.querySelector('[data-seal-error]');
        const box = document.querySelector('[data-seal-box]');
        const empty = name.textContent;
        const saved = Array.from(box.childNodes);

        function show(text, picture) {
            name.textContent = text || empty;
            error.hidden = true;
            area.classList.remove('bad');
            box.replaceChildren(...(picture ? [picture] : saved));
        }

        function refuse() {
            input.value = '';
            show();
            error.querySelector('span').textContent = area.dataset.seal;
            error.hidden = false;
            area.classList.add('bad');
        }

        async function check() {
            const file = input.files[0];
            if (!file) { show(); return; }
            if (!/\.png$/i.test(file.name) || file.size > MAX_BYTES) { refuse(); return; }
            try {
                const canvas = await draw(file);
                // اختيرت صورة أخرى قبل اكتمال هذه.
                if (input.files[0] !== file) { return; }
                await resave(input, canvas, file.name);
                show(file.name, preview(canvas));
            } catch {
                refuse();
            }
        }

        input.addEventListener('change', check);
        dropping(area, function (files) { input.files = files; check(); });
    }

    document.querySelectorAll('[data-seal]').forEach(sealArea);
})();
