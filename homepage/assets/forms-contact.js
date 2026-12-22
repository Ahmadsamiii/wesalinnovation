/* وصال: نموذج التواصل مع مرفقات (حتى 5 ملفات). */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, $$ = WF.$$, t = WF.t, S = WF.S;
  var form = $('#wf-form'), banner = $('#wf-banner'), status = $('#wf-status'), sendBtn = $('#btn-send');
  var typeEl = $('#type'), descEl = $('#desc'), consentEl = $('#consent'), svcNote = $('#svc-note');
  var store = WF.draft('contact'), attempted = false, idem = WF.idem();

  var person = WF.page.personal(function () { if (attempted) WF.setErr($('#ph'), person.phone.test()); save(); });
  var up = WF.upload.mount('up', { max: 5 });
  WF.page.counter(descEl, $('#desc-cnt'));

  var rules = person.rules.concat([
    { ctl: typeEl, test: function () { return WF.checkedVal('type', typeEl) ? '' : t('type'); } },
    { ctl: descEl, test: function () { return descEl.value.trim().length < 10 ? t('desc') : ''; } },
    { ctl: consentEl, test: function () { return consentEl.checked ? '' : t('consent'); } }
  ]);
  WF.page.bindLive(rules, function () { return attempted; });
  $$('input[name=type]', typeEl).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards(typeEl); svcNote.hidden = i.value !== 'svc'; }); });
  $$('input[name=gender]', $('#gender')).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards($('#gender')); }); });

  function save() {
    var d = person.save(); d.type = WF.checkedVal('type', typeEl); d.desc = descEl.value; d.consent = consentEl.checked;
    store.save(d);
  }
  form.addEventListener('input', WF.debounce(save, 300)); form.addEventListener('change', save);
  (function restore() {
    var d = store.load();
    if (!d) return;
    person.load(d); descEl.value = d.desc || ''; consentEl.checked = !!d.consent;
    if (d.type) WF.setChecked('type', d.type, typeEl);
    $('#desc-cnt').textContent = descEl.value.length + ' / 1000';
  })();
  WF.syncCards(typeEl); WF.syncCards($('#gender'));
  svcNote.hidden = WF.checkedVal('type', typeEl) !== 'svc';

  var FIELD = { type: typeEl, name: $('#name'), gender: $('#gender'), phone: $('#ph'), email: $('#email'), desc: descEl, consent: consentEl, file: $('#up-in'), files: $('#up-in') };
  function serverError(res) {
    var d = res.data, f = FIELD[d.field];
    if (f) { WF.setErr(f, WF.errText(res, 'banner')); WF.showAlert(banner, t('banner')); (f.tagName === 'FIELDSET' ? $('input', f) : f).focus(); return; }
    WF.showAlert(banner, WF.errText(res));
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault(); attempted = true;
    if (!WF.runRules(rules, null)) { $('.msg', banner).textContent = t('banner'); banner.hidden = false; return; }
    banner.hidden = true;
    var p = person.values(), fd = new FormData(), type = WF.checkedVal('type', typeEl);
    fd.append('type', type); fd.append('name', p.name); fd.append('gender', p.gender); fd.append('phone', p.phone); fd.append('email', p.email);
    fd.append('desc', descEl.value.trim()); fd.append('consent', 'true'); fd.append('lang', WF.lang);
    var sig = ['type', 'name', 'gender', 'phone', 'email', 'desc'].map(function (k) { return fd.get(k); }).concat(up.files().map(function (f) { return f.name + f.size; })).join('|');
    fd.append('idem', idem.next(sig));
    up.files().forEach(function (f) { fd.append('files[]', f, f.name); });
    WF.guard(sendBtn, status, function () { return WF.api('POST', { action: 'contact' }, fd, true); }).then(function (r) {
      if (!r) return;
      if (!r.ok) return serverError(r);
      store.clear(); idem.done(); form.hidden = true;
      WF.page.done($('#wf-done'), {
        title: t('doneCnt'), sub: t('doneCntSub'),
        rows: [[t('sumType'), S.types[type]], [t('sumName'), p.name], [t('sumPhone'), person.phone.get().intl, 'ltr'], [t('sumMsgRef'), r.data.ref, 'ltr']],
        cta: [{ href: WF.trackUrl(r.data.ref, r.data.token), label: t('trackCnt'), pri: true }, { href: S.homeUrl, label: t('backHome') }]
      });
      WF.announce(t('doneCnt'));
    }, function (x) { WF.showAlert(banner, WF.failMsg(x)); });
  });
})();
