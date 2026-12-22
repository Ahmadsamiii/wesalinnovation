/* وصال: أدوات مشتركة بين صفحات الطلب والاستشارة والتواصل: بيانات الشخص، والتحقق الحي، وشاشة النجاح. */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, $$ = WF.$$, esc = WF.esc;

  /* بعد أول محاولة إرسال فاشلة يُعاد فحص كل حقل عند تغييره فيزول خطؤه أو يتحدّث */
  function bindLive(rules, attempted) {
    rules.forEach(function (r) {
      var ev = function () { if (attempted()) WF.setErr(r.ctl, r.test()); };
      var targets = r.ctl.tagName === 'FIELDSET' ? $$('input,select,textarea', r.ctl) : [r.ctl];
      targets.forEach(function (el) { el.addEventListener('input', ev); el.addEventListener('change', ev); });
      if (r.extra) r.extra(ev);
    });
  }

  /* الاسم والجنس والجوال والبريد: حقول مشتركة بين الاستشارة والتواصل */
  function personal(onAny) {
    var ph = WF.phone.mount('ph', onAny);
    var name = $('#name'), email = $('#email'), gender = $('#gender');
    var rules = [
      { ctl: name, test: function () { return WF.nameErr(name.value); } },
      { ctl: gender, test: function () { return WF.checkedVal('gender', gender) ? '' : WF.t('gender'); } },
      { ctl: $('#ph'), test: ph.test },
      { ctl: email, test: function () { return WF.emailErr(email.value); } }
    ];
    return {
      phone: ph, rules: rules,
      values: function () { return { name: name.value.replace(/\s+/g, ' ').trim(), gender: WF.checkedVal('gender', gender), phone: ph.get().e164, email: email.value.trim() }; },
      save: function () { return { name: name.value, gender: WF.checkedVal('gender', gender), ph: ph.state(), email: email.value }; },
      load: function (d) {
        if (!d) return;
        name.value = d.name || ''; email.value = d.email || '';
        if (d.gender) WF.setChecked('gender', d.gender, gender);
        if (d.ph) ph.set(d.ph.raw, d.ph.cc, d.ph.manual);
      }
    };
  }

  /* عدّاد الأحرف لحقل نصي طويل */
  function counter(ta, out) {
    function up() { out.textContent = ta.value.length + ' / 1000'; }
    ta.addEventListener('input', up); up();
    return up;
  }

  /* شاشة النجاح. o: {title,sub,rows:[[k,v,dir]],cta:[{href,label,pri}],qr:{url,note,sub,ref}} */
  function done(root, o) {
    var h = '<div class="wf-tick" aria-hidden="true">' + WF.icon('check') + '</div><h1 tabindex="-1">' + esc(o.title) + '</h1><p>' + esc(o.sub) + '</p>';
    if (o.qr) {
      h += '<div class="wf-qr"><div class="wf-qr-box"><div class="wf-qr-fr" role="img" aria-label="' + esc(WF.t('qrAlt')) + '">' + WF.qrSvg(o.qr.url) + '</div><b dir="ltr">' + esc(o.qr.ref) + '</b></div>' +
        '<div class="wf-qr-tx"><b>' + esc(WF.t('qrReq')) + '</b><span>' + esc(WF.t('qrReqSub')) + '</span></div></div>';
    }
    if (o.rows) {
      h += '<dl class="wf-sum" >' + o.rows.map(function (r) {
        return '<div><dt class="k">' + esc(r[0]) + '</dt><dd class="v" dir="' + (r[2] || WF.S.dir) + '">' + esc(r[1]) + '</dd></div>';
      }).join('') + '</dl>';
    }
    h += '<div class="wf-cta">' + o.cta.map(function (c) {
      return '<a class="wf-btn' + (c.pri ? ' pri' : '') + '" href="' + esc(c.href) + '">' + esc(c.label) + (c.pri ? WF.icon('arrow', 'flip') : '') + '</a>';
    }).join('') + '</div>';
    root.innerHTML = h; root.hidden = false;
    var t = $('h1', root);
    t.focus();
    try { root.scrollIntoView({ block: 'start' }); } catch (e) { /* قديم */ }
  }

  /* يحوّل خطأ 422 من الخادم إلى حقل: map هو {اسم_الحقل_في_الواجهة: عنصر}. يعيد العنصر أو null */
  function serverField(map, field) { return field && map[field] ? map[field] : null; }

  WF.page = { bindLive: bindLive, personal: personal, counter: counter, done: done, serverField: serverField };
})();
