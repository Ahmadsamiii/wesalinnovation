/* وصال: نموذج طلب الخدمة بأربع خطوات (الشركة خطوة مشروطة). */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, $$ = WF.$$, esc = WF.esc, t = WF.t;
  var form = $('#wf-form'), banner = $('#wf-banner'), status = $('#wf-status');
  var nameEl = $('#name'), emailEl = $('#email'), capEl = $('#cap'), coAr = $('#co-ar'), coEn = $('#co-en');
  var countryEl = $('#country'), cityEl = $('#city'), svcEl = $('#svc'), detailsEl = $('#details');
  var prevBtn = $('#btn-prev'), nextBtn = $('#btn-next'), nav = $('#wf-nav'), stepsBox = $('#wf-steps'), doneBox = $('#wf-done');
  var store = WF.draft('request'), idem = WF.idem();
  var step = 'you', attempted = false, backToReview = false;

  var phone = WF.phone.mount('ph', function () { if (attempted) WF.setErr($('#ph'), phone.test()); save(); });
  var up = WF.upload.mount('up', { max: 1 });
  WF.page.counter(detailsEl, $('#details-cnt'));

  var cap = function () { return WF.checkedVal('cap', capEl); };
  var flow = function () { return cap() === 'company' ? ['you', 'org', 'svc', 'rev'] : ['you', 'svc', 'rev']; };
  var isAr = WF.lang === 'ar';

  var RULES = {
    you: [
      { ctl: nameEl, test: function () { return WF.nameErr(nameEl.value); } },
      { ctl: $('#ph'), test: function () { return phone.test(); } },
      { ctl: emailEl, test: function () { return WF.emailErr(emailEl.value); } },
      { ctl: capEl, test: function () { return cap() ? '' : t('cap'); } }
    ],
    org: [
      { ctl: coAr, test: function () { return isAr || coAr.value.trim() ? WF.orgNameErr(coAr.value, 'ar') : ''; } },
      { ctl: coEn, test: function () { return WF.orgNameErr(coEn.value, 'en'); } }
    ],
    svc: [
      { ctl: svcEl, test: function () { return WF.checkedVal('svc', svcEl) ? '' : t('svc'); } },
      { ctl: detailsEl, test: function () { return detailsEl.value.trim().length < 10 ? t('details') : ''; } }
    ],
    rev: []
  };
  var allRules = [].concat(RULES.you, RULES.org, RULES.svc);
  WF.page.bindLive(allRules, function () { return attempted; });

  /* ---------- المسودة ---------- */
  function save() {
    store.save({
      step: step === 'rev' ? 'rev' : step, name: nameEl.value, ph: phone.state(), email: emailEl.value, cap: cap(), coAr: coAr.value, coEn: coEn.value,
      country: countryEl.value, city: cityEl.value, svc: WF.checkedVal('svc', svcEl), details: detailsEl.value
    });
  }
  function restore() {
    var d = store.load();
    if (!d) return;
    nameEl.value = d.name || ''; emailEl.value = d.email || ''; coAr.value = d.coAr || ''; coEn.value = d.coEn || ''; detailsEl.value = d.details || '';
    if (d.ph) phone.set(d.ph.raw, d.ph.cc, d.ph.manual);
    if (d.cap) WF.setChecked('cap', d.cap, capEl);
    if (d.svc) WF.setChecked('svc', d.svc, svcEl);
    if (d.country) countryEl.value = d.country;
    if (d.city) cityEl.value = d.city;
    $('#details-cnt').textContent = detailsEl.value.length + ' / 1000';
    if (d.step && flow().indexOf(d.step) >= 0) step = d.step;
  }
  form.addEventListener('input', WF.debounce(save, 300)); form.addEventListener('change', save);

  /* ---------- الخطوات ---------- */
  function renderSteps() {
    var f = flow(), idx = f.indexOf(step);
    stepsBox.innerHTML = '<div class="wf-steps-h"><h1 class="wf-title">' + esc(t('pageTitle')) + '</h1><span class="wf-count-s">' + esc(t('stepOf', { n: idx + 1, m: f.length })) + '</span></div><ol class="wf-stl">' +
      f.map(function (k, i) {
        var cls = i < idx ? 'done' : i === idx ? 'cur' : '';
        return '<li class="' + cls + '"' + (i === idx ? ' aria-current="step"' : '') + '><b>' + (i < idx ? WF.icon('check') : '<bdi dir="ltr">' + (i + 1) + '</bdi>') + '</b><span>' + esc(t('steps')[k]) + '</span></li>';
      }).join('') + '</ol>';
  }
  function show(to, focus) {
    step = to; attempted = false; banner.hidden = true;
    $$('[data-step]', form).forEach(function (p) { p.hidden = p.getAttribute('data-step') !== to; });
    renderSteps();
    prevBtn.style.visibility = flow().indexOf(to) > 0 ? 'visible' : 'hidden';
    prevBtn.tabIndex = flow().indexOf(to) > 0 ? 0 : -1;
    nextBtn.firstChild.textContent = to === 'rev' ? t('sendReq') : t('next');
    $('#city-w').hidden = countryEl.value !== 'sa';
    if (to === 'rev') buildReview();
    save();
    if (focus) {
      var h = $('[data-step="' + to + '"] .wf-h');
      if (h) { h.focus(); try { h.scrollIntoView({ block: 'start' }); } catch (e) { /* قديم */ } }
      WF.announce(t('stepNow', { n: flow().indexOf(to) + 1, m: flow().length, t: t('steps')[to] }));
    }
  }
  function opt(sel) { var o = sel.options[sel.selectedIndex]; return o ? o.text : ''; }
  function buildReview() {
    var K = t('sumK'), co = cap() === 'company', f = up.files()[0], rows = [
      [K.name, nameEl.value.replace(/\s+/g, ' ').trim(), 'you', isAr ? 'rtl' : 'ltr'], [K.phone, phone.get().intl, 'you', 'ltr'], [K.email, emailEl.value.trim(), 'you', 'ltr']
    ];
    if (co) {
      rows.push([K.co, coAr.value.trim() ? (isAr ? coAr.value.trim() + ' | ' + coEn.value.trim() : coEn.value.trim() + ' | ' + coAr.value.trim()) : coEn.value.trim(), 'org', 'auto']);
      rows.push([K.hq, opt(countryEl) + (countryEl.value === 'sa' ? (isAr ? '، ' : ', ') + opt(cityEl) : ''), 'org', isAr ? 'rtl' : 'ltr']);
    } else rows.push([K.cap, K.self, 'you', isAr ? 'rtl' : 'ltr']);
    rows.push([K.svc, t('services')[WF.checkedVal('svc', svcEl)] || '', 'svc', isAr ? 'rtl' : 'ltr'], [K.det, detailsEl.value.trim(), 'svc', 'auto']);
    if (f) rows.push([K.file, f.name, 'svc', 'ltr']);
    $('#rev-list').innerHTML = rows.map(function (r) {
      return '<div role="listitem"><span class="k">' + esc(r[0]) + '</span><span class="v" dir="' + r[3] + '">' + esc(r[1]) + '</span><button type="button" class="wf-edit" data-go="' + r[2] + '" aria-label="' + esc(t('edit') + ': ' + r[0]) + '">' + esc(t('edit')) + '</button></div>';
    }).join('');
  }
  $('#rev-list').addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-go]') : null;
    if (b) { backToReview = true; show(b.getAttribute('data-go'), true); }
  });
  $$('input[name=cap]', capEl).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards(capEl); renderSteps(); }); });
  $$('input[name=svc]', svcEl).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards(svcEl); }); });
  countryEl.addEventListener('change', function () { $('#city-w').hidden = countryEl.value !== 'sa'; });

  prevBtn.addEventListener('click', function () { var f = flow(); backToReview = false; show(f[Math.max(0, f.indexOf(step) - 1)], true); });
  nextBtn.addEventListener('click', function () {
    attempted = true;
    if (!WF.runRules(RULES[step], null)) { $('.msg', banner).textContent = t('banner'); banner.hidden = false; return; }
    attempted = false;
    if (step === 'rev') return submit();
    var f = flow(), nx = f[f.indexOf(step) + 1];
    if (backToReview) { backToReview = false; nx = 'rev'; }
    show(nx, true);
  });

  /* ---------- الإرسال ---------- */
  function payload() {
    var co = cap() === 'company', p = {
      name: nameEl.value.replace(/\s+/g, ' ').trim(), phone: phone.get().e164, email: emailEl.value.trim(), capacity: cap(),
      service: WF.checkedVal('svc', svcEl), details: detailsEl.value.trim(), lang: WF.lang
    };
    if (co) { p.company_ar = coAr.value.trim(); p.company_en = coEn.value.trim(); p.country = countryEl.value; if (countryEl.value === 'sa') p.city = cityEl.value; }
    return p;
  }
  var FIELD = { name: ['you', nameEl], phone: ['you', $('#ph')], email: ['you', emailEl], capacity: ['you', capEl], company_ar: ['org', coAr], company_en: ['org', coEn],
    country: ['org', countryEl], city: ['org', cityEl], service: ['svc', svcEl], details: ['svc', detailsEl], file: ['svc', $('#up-in')] };
  function serverError(res) {
    var d = res.data, m = d.field && FIELD[d.field];
    if (m) { show(m[0], false); WF.setErr(m[1], WF.errText(res, 'banner')); WF.showAlert(banner, t('banner')); m[1].focus(); return; }
    WF.showAlert(banner, WF.errText(res));
  }
  function submit() {
    var p = payload(), f = up.files()[0], body = p, isForm = false;
    p.idem = idem.next(JSON.stringify(p) + (f ? '|' + f.name + '|' + f.size : ''));
    if (f) { body = new FormData(); Object.keys(p).forEach(function (k) { body.append(k, p[k]); }); body.append('file', f, f.name); isForm = true; }
    banner.hidden = true;
    WF.guard(nextBtn, status, function () { return WF.api('POST', { action: 'request' }, body, isForm); }).then(function (r) {
      if (!r) return;
      if (!r.ok) return serverError(r);
      success(r.data);
    }, function (e) { WF.showAlert(banner, WF.failMsg(e)); });
  }
  function success(d) {
    store.clear(); idem.done();
    var url = location.origin + WF.trackUrl(d.ref, d.token);
    stepsBox.hidden = true; nav.hidden = true; banner.hidden = true;
    $$('[data-step]', form).forEach(function (p) { p.hidden = true; });
    WF.page.done(doneBox, {
      title: t('doneReq'), sub: t('doneReqSub'), qr: { url: url, ref: d.ref },
      cta: [{ href: WF.trackUrl(d.ref, d.token), label: t('trackReq'), pri: true }, { href: WF.S.homeUrl, label: t('backHome') }]
    });
    document.title = t('doneReq') + ' | ' + document.title.split(' | ').pop();
    WF.announce(t('doneReq'));
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); });

  restore(); WF.syncCards(capEl); WF.syncCards(svcEl); show(step, false);
})();
