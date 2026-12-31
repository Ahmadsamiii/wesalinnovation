/*
 * معاينة العقد بصيغة PDF: يُحمَّل الملف في الإطار حين يعرض المتصفح ملفات PDF في الصفحة، فلا يُبنى ملف لا يراه أحد.
 * ومن لا يعرضها، أو لا يشغّل السكربت، تبقى له النسخة النصية. وزر الطباعة يطبع الملف الظاهر، فإن لم يسمح المتصفح فُتح الملف في تبويب.
 */
(function () {
    'use strict';

    const frame = document.getElementById('contract-file');
    const reading = document.querySelector('.viewer-fallback');
    const print = document.querySelector('[data-print]');

    if (!frame) { return; }

    if (navigator.pdfViewerEnabled !== false) {
        frame.src = frame.dataset.file;
        frame.hidden = false;
        if (reading) { reading.hidden = true; }
    }

    if (print) {
        print.addEventListener('click', function () {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (error) {
                window.open(frame.dataset.file, '_blank', 'noopener');
            }
        });
    }
})();
