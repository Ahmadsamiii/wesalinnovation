/* وصال: نواة صفحات النماذج والتتبع. أدوات عامة، والاتصال بالواجهة البرمجية، والمسودة، والحقول، وأسطر الأخطاء. */
(function () {
  'use strict';
  var D = document, H = D.documentElement;
  var LANG = H.getAttribute('lang') === 'en' ? 'en' : 'ar';
  var S = (window.WF_I18N || {})[LANG] || {};
  var API = '/api/company.php';
  var TIMEOUT_MS = 45000, FILE_TIMEOUT_MS = 90000;
  var ICONS = {
    check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>', chev: '<path d="M6 9l6 6 6-6"/>', up: '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
    file: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
    alert: '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>', clock: '<path d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2"/>',
    arrow: '<path d="M20 12H4M10 6l-6 6 6 6"/>', ne: '<path d="M7 17L17 7M8 7h9v9"/>', cal: '<path d="M4 6h16v14H4zM4 10h16M8 3v4M16 3v4"/>',
    dl: '<path d="M12 4v12M7 11l5 5 5-5M4 20h16"/>', left: '<path d="M9 6l6 6-6 6"/>', right: '<path d="M15 6l-6 6 6 6"/>'
  };
  var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  var AR_NAME = /^[\u0621-\u064A\u0671\u064B-\u0652\u0640 ]+$/, EN_NAME = /^[A-Za-z][A-Za-z .'-]*$/;

  function t(key, vars) {
    var v = S[key];
    if (typeof v !== 'string') return v === undefined ? key : v;
    return v.replace(/\{(\w+)\}/g, function (m, k) { return vars && vars[k] !== undefined ? vars[k] : m; });
  }
  function $(sel, root) { return (root || D).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || D).querySelectorAll(sel)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function icon(n, cls) { return '<svg class="' + (cls || '') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONS[n] + '</svg>'; }
  function toLatin(s) { return String(s || '').replace(/[\u0660-\u0669]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); }).replace(/[\u06F0-\u06F9]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); }); }
  function debounce(fn, ms) { var h; return function () { var a = arguments, c = this; clearTimeout(h); h = setTimeout(function () { fn.apply(c, a); }, ms); }; }

  /* ---------- مسودة النموذج (sessionStorage، بلا الملفات) ---------- */
  function draft(key) {
    var k = 'wf:' + key + ':' + LANG;
    return {
      load: function () { try { return JSON.parse(sessionStorage.getItem(k)) || null; } catch (e) { return null; } },
      save: function (o) { try { sessionStorage.setItem(k, JSON.stringify(o)); } catch (e) { /* التخزين غير متاح */ } },
      clear: function () { try { sessionStorage.removeItem(k); } catch (e) { /* لا شيء */ } }
    };
  }

  /* ---------- الاتصال بالواجهة البرمجية ---------- */
  /* يعيد {ok,status,data}. الفشل الشبكي أو غير JSON يُرفض بـ {kind:'network'|'timeout'|'server'} */
  function api(method, query, body, isForm) {
    var q = Object.keys(query).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(query[k]); }).join('&');
    var ctl = typeof AbortController === 'function' ? new AbortController() : null;
    var opt = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    var timedOut = false, timer;
    if (ctl) { opt.signal = ctl.signal; timer = setTimeout(function () { timedOut = true; ctl.abort(); }, isForm ? FILE_TIMEOUT_MS : TIMEOUT_MS); }
    if (body !== undefined) {
      if (isForm) opt.body = body; else { opt.body = JSON.stringify(body); opt.headers['Content-Type'] = 'application/json'; }
    }
    return fetch(API + '?' + q, opt).then(function (r) {
      clearTimeout(timer);
      return r.text().then(function (txt) {
        var data = null;
        try { data = JSON.parse(txt); } catch (e) { data = null; }
        if (!data || typeof data !== 'object') throw { kind: 'server', status: r.status };
        if (r.status >= 500 && data.ok !== false) throw { kind: 'server', status: r.status };
        return { ok: !!data.ok && r.ok, status: r.status, data: data };
      });
    }, function () { clearTimeout(timer); throw { kind: timedOut ? 'timeout' : 'network' }; });
  }

  /* ---------- أخطاء الحقول ---------- */
  function errEl(ctl) { return D.getElementById(ctl.getAttribute('data-err') || (ctl.id + '-e')); }
  function setErr(ctl, msg) {
    var e = errEl(ctl);
    if (e) e.textContent = msg || '';
    ctl.setAttribute('aria-invalid', msg ? 'true' : 'false');
    return !msg;
  }
  /* يفحص قائمة قواعد [{ctl,test}] ويظهر الأخطاء، ويركّز أول حقل خاطئ، ويعيد true إن صحّت كلها */
  function runRules(rules, banner) {
    var first = null;
    rules.forEach(function (r) {
      var m = r.test();
      setErr(r.ctl, m);
      if (m && !first) first = r.focus || r.ctl;
    });
    if (banner) banner.hidden = !first;
    if (first) { if (first.tagName === 'FIELDSET') first = $('input,button', first) || first; first.focus(); }
    return !first;
  }
  function nameErr(raw) {
    var nm = String(raw || '').replace(/\s+/g, ' ').trim();
    if (!nm) return t('name');
    if (!(LANG === 'ar' ? AR_NAME : EN_NAME).test(nm)) return t('nameLang');
    return nm.split(' ').length < 2 ? t('nameTwo') : '';
  }
  function emailErr(v) { return EMAIL_RE.test(String(v || '').trim()) ? '' : t('email'); }
  function orgNameErr(v, lang) {
    v = String(v || '').trim();
    var hasAr = /[\u0600-\u06FF]/.test(v), hasEn = /[A-Za-z]/.test(v);
    if (v.length < 2) return t(lang === 'ar' ? 'coAr' : 'coEn');
    if (lang === 'ar') return hasAr && !hasEn ? '' : t('coAr');
    return hasEn && !hasAr ? '' : t('coEn');
  }

  /* بطاقات الاختيار (راديو حقيقي): تزامن صنف sel مع الحالة */
  function syncCards(root) {
    $$('.wf-card', root).forEach(function (c) { var i = $('input', c); c.classList.toggle('sel', !!(i && i.checked)); });
  }
  function checkedVal(name, root) { var i = $('input[name="' + name + '"]:checked', root); return i ? i.value : ''; }
  function setChecked(name, val, root) { $$('input[name="' + name + '"]', root).forEach(function (i) { i.checked = i.value === val; }); syncCards(root); }

  /* ---------- إرسال محمي من التكرار ---------- */
  /* run: دالة تعيد وعدًا. تعطّل الزر وتعرض حالة «جارٍ الإرسال» ثم تعيد التفعيل عند الفشل */
  function guard(btn, statusEl, run) {
    if (btn.getAttribute('data-busy') === '1') return Promise.resolve(null);
    var label = btn.innerHTML;
    btn.setAttribute('data-busy', '1'); btn.disabled = true; btn.setAttribute('aria-busy', 'true');
    btn.innerHTML = '<span class="wf-sp" aria-hidden="true"></span><span>' + esc(t('sending')) + '…</span>';
    if (statusEl) statusEl.textContent = t('sendingStatus');
    function release() { btn.removeAttribute('data-busy'); btn.disabled = false; btn.removeAttribute('aria-busy'); btn.innerHTML = label; if (statusEl) statusEl.textContent = ''; }
    return run().then(function (r) { release(); return r; }, function (e) { release(); throw e; });
  }
  /* مفتاح idem: يُولَّد عند أول محاولة ويثبت مع إعادة المحاولة لنفس البيانات، ويتجدد بعد النجاح أو إذا تغيّرت البيانات */
  function newKey() {
    var c = window.crypto || window.msCrypto, k = '';
    try { if (c && c.randomUUID) return c.randomUUID(); } catch (e) { /* قديم */ }
    try { if (c && c.getRandomValues) { var a = new Uint8Array(16); c.getRandomValues(a); for (var i = 0; i < a.length; i++) k += (a[i] < 16 ? '0' : '') + a[i].toString(16); return k; } } catch (e2) { /* قديم */ }
    while (k.length < 32) k += Math.random().toString(16).slice(2);
    return k.slice(0, 32);
  }
  function idem() {
    var key = null, sig = null;
    return {
      next: function (signature) { if (!key || sig !== signature) { key = newKey(); sig = signature; } return key; },
      done: function () { key = null; sig = null; }
    };
  }
  /* نص خطأ الخادم لا يُعرض إلا إذا كان رد 4xx بنص وبرمز وبلغة الصفحة نفسها، وغير ذلك رسالتنا المحلية المترجمة */
  var AR_RE = /[\u0600-\u06FF]/;
  function errText(r, fallback) {
    var d = r && r.data, s = d && typeof d.error === 'string' ? d.error.trim() : '';
    if (r && r.status < 500 && d && d.code && s && AR_RE.test(s) === (LANG === 'ar')) return s;
    return t(fallback || 'serverErr');
  }
  function failMsg(e) { return t(e && e.kind === 'timeout' ? 'timeoutErr' : e && e.kind === 'network' ? 'netErr' : 'serverErr'); }
  /* رسالة تنبيه عامة أعلى النموذج، تتلقى التركيز لقارئ الشاشة */
  function showAlert(box, msg) {
    var s = $('.msg', box);
    if (s) s.textContent = msg;
    box.hidden = false;
    box.setAttribute('tabindex', '-1');
    box.focus();
  }
  function trackUrl(ref, token) { return (LANG === 'ar' ? '/track/' : '/en/track/') + '?ref=' + encodeURIComponent(ref) + '&t=' + encodeURIComponent(token); }
  function qrSvg(url) {
    var Q = window.MahfalQR;
    return Q ? Q.svg(url, { ecc: 'M', margin: 4, dark: '#20134f', light: '#ffffff' }) : '';
  }
  function announce(msg) {
    var l = $('#wf-live');
    if (l) { l.textContent = ''; setTimeout(function () { l.textContent = msg; }, 30); }
  }
  function fmtSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' ' + t('fMB') : Math.max(1, Math.round(b / 1024)) + ' ' + t('fKB'); }
  function fmt2(n) { return n < 10 ? '0' + n : String(n); }
  function fmtTime(x) { var h24 = Math.floor(x / 60), h = ((h24 + 11) % 12) + 1; return h + ':' + fmt2(x % 60) + ' ' + (h24 % 24 < 12 ? t('am') : t('pm')); }
  function dateLabel(iso) {
    var p = iso.split('-').map(Number), d = new Date(Date.UTC(p[0], p[1] - 1, p[2]));
    return t('dateFmt', { wd: S.days[d.getUTCDay()], d: p[2], mo: S.months[p[1] - 1], y: p[0] });
  }

  window.WF = {
    lang: LANG, rtl: LANG === 'ar', S: S, t: t, $: $, $$: $$, esc: esc, icon: icon, toLatin: toLatin, debounce: debounce, draft: draft, api: api,
    setErr: setErr, runRules: runRules, nameErr: nameErr, emailErr: emailErr, orgNameErr: orgNameErr, syncCards: syncCards, checkedVal: checkedVal,
    setChecked: setChecked, errText: errText, idem: idem, guard: guard, failMsg: failMsg, showAlert: showAlert, trackUrl: trackUrl, qrSvg: qrSvg, announce: announce,
    fmtSize: fmtSize, fmtTime: fmtTime, dateLabel: dateLabel, fmt2: fmt2, EMAIL_RE: EMAIL_RE
  };

  /* زر اللغة: يحفظ اختيار اللغة بالمفتاح نفسه الذي تقرؤه الصفحة الرئيسية ويحفظ ?ref وt عند التبديل */
  (function () {
    var b = D.getElementById('wf-lang'); if (!b) return;
    b.setAttribute('href', b.getAttribute('data-path') + location.search);
    b.addEventListener('click', function () { try { localStorage.setItem('wesal-lang', b.getAttribute('data-lang')); } catch (e) { /* التخزين محظور */ } });
  })();
})();
