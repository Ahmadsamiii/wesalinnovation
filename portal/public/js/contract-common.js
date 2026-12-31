/* أدوات مشتركة بين شاشات العقد: الطلبات إلى الخادم، وحفظ ما لم يكتمل. */
(function () {
    'use strict';

    function all(selector, root) {
        return Array.from((root || document).querySelectorAll(selector));
    }

    /* يرجع بيانات الرد، أو يرفض برسالة الخادم إن أرسلها، وبلا رسالة إن انقطع الاتصال. */
    async function request(method, url, body) {
        const headers = { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' };
        const form = body instanceof FormData;
        if (body && !form) { headers['Content-Type'] = 'application/json'; }

        const response = await fetch(url, { method: method, headers: headers, body: form ? body : body && JSON.stringify(body), redirect: 'error' });
        // انتهت الجلسة: تُطلب الصفحة من جديد فيظهر الدخول، وما كُتب محفوظ في التبويب.
        if (response.status === 401 || response.status === 419) { window.Contract.expired = true; location.reload(); }
        const data = await response.json().catch(function () { return {}; });
        if (!response.ok) { throw Object.assign(new Error('refused'), { status: response.status, text: messageOf(response.status, data) }); }

        return data;
    }

    /* رسائل 5xx وما يشبهها تأتي من إطار العمل بالإنجليزية، فلا تُعرض. */
    function messageOf(status, data) {
        return [409, 422].includes(status) && data.message ? data.message : null;
    }

    function show(element, text) {
        element.textContent = text;
        element.hidden = !text;
    }

    /* ما كُتب ولم يُحفظ بعد يبقى في التبويب وحده، ويُحذف عند الحفظ أو الإلغاء. */
    const kept = {
        get: function (key) {
            try { return JSON.parse(sessionStorage.getItem('contract.' + key)); } catch (error) { return null; }
        },
        set: function (key, value) {
            try { sessionStorage.setItem('contract.' + key, JSON.stringify(value)); } catch (error) { /* التخزين مغلق في هذا المتصفح. */ }
        },
        drop: function (key) {
            try { sessionStorage.removeItem('contract.' + key); } catch (error) { /* التخزين مغلق في هذا المتصفح. */ }
        },
        /* يحذف كل ما يبدأ مفتاحه بهذه البداية. */
        forget: function (start) {
            try {
                Object.keys(sessionStorage).filter(function (key) { return key.startsWith('contract.' + start); })
                    .forEach(function (key) { sessionStorage.removeItem(key); });
            } catch (error) { /* التخزين مغلق في هذا المتصفح. */ }
        }
    };

    /* الضغط مرتين على زر الإرسال لا يرسل طلبين. الرجوع إلى الصفحة يعيد الزر. */
    function once(form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.sent) { event.preventDefault(); return; }
            setTimeout(function () { if (!event.defaultPrevented) { form.dataset.sent = '1'; } }, 0);
        });
        window.addEventListener('pageshow', function () { delete form.dataset.sent; });
    }

    // التوقيع المرسوم لا يبقى في التبويب بعد اكتمال التوقيع.
    all('[data-signed]').forEach(function (mark) { kept.forget('sign.' + mark.dataset.signed + '.'); });

    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const glide = calm ? 'auto' : 'smooth';

    /* على الجوال: زر الملاحظة في الشريط الثابت يفتح نموذجها في لوحة القرار ويقف فيه. وبلا برمجة ينقل إليها. */
    all('[data-open-return]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            const form = document.querySelector('.decision details.ask form[action$="/return"]');
            if (!form) { return; }
            event.preventDefault();
            form.closest('details').open = true;
            form.querySelector('textarea').focus({ preventScroll: true });
            form.scrollIntoView({ block: 'center', behavior: glide });
        });
    });

    window.Contract = { glide: glide, all: all, request: request, show: show, kept: kept, once: once };
})();
