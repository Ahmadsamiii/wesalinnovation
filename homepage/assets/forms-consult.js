/* وصال: حجز استشارة بتقويم كامل (شهران) من الواجهة البرمجية. الأوقات بتوقيت الرياض. */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, $$ = WF.$$, esc = WF.esc, t = WF.t, S = WF.S;
  var form = $('#wf-form'), banner = $('#wf-banner'), status = $('#wf-status'), sendBtn = $('#btn-send');
  var noteEl = $('#note'), topicEl = $('#topic'), durEl = $('#dur'), consentEl = $('#consent'), whenEl = $('#when'), calBox = $('#cal'), slotsBox = $('#slots');
  var store = WF.draft('consult'), attempted = false, idem = WF.idem();
  var st = { dur: '', date: '', time: 0, month: 0, cache: {}, state: 'idle', focusDate: '' };
  var DUR_MIN = { s: 20, m: 45, l: 120 };

  var person = WF.page.personal(function () { if (attempted) WF.setErr($('#ph'), person.phone.test()); save(); });
  WF.page.counter(noteEl, $('#note-cnt'));

  /* ---------- الأشهر بتوقيت الرياض ---------- */
  function riyadhToday() {
    var p = {};
    new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Riyadh', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
    return { y: +p.year, m: +p.month, d: +p.day };
  }
  var today = riyadhToday();
  var months = [0, 1].map(function (i) { var m = today.m - 1 + i; return { y: today.y + Math.floor(m / 12), m: (m % 12) + 1 }; });
  function ym(o) { return o.y + '-' + WF.fmt2(o.m); }
  function iso(o, d) { return ym(o) + '-' + WF.fmt2(d); }
  function dim(o) { return new Date(Date.UTC(o.y, o.m, 0)).getUTCDate(); }
  function wd(o, d) { return new Date(Date.UTC(o.y, o.m - 1, d)).getUTCDay(); }

  /* ---------- جلب المواعيد ---------- */
  function ck(dur, o) { return dur + '|' + ym(o); }
  function loadSlots() {
    if (!st.dur) { render(); return Promise.resolve(); }
    var dur = st.dur, need = months.filter(function (o) { return !st.cache[ck(dur, o)]; });
    if (!need.length) { st.state = 'ok'; toAvail(); render(); return Promise.resolve(); }
    st.state = 'load'; render();
    return Promise.all(need.map(function (o) {
      return WF.api('GET', { action: 'slots', dur: dur, month: ym(o), lang: WF.lang }).then(function (r) {
        if (!r.ok) throw { kind: 'server' };
        st.cache[ck(dur, o)] = r.data.days || {};
      });
    })).then(function () { if (dur === st.dur) { st.state = 'ok'; toAvail(); render(); } }, function () { if (dur === st.dur) { st.state = 'err'; render(); } });
  }
  function daysOf(o) { return st.cache[ck(st.dur, o)] || {}; }
  function hasAvail(o) { var d = daysOf(o); return Object.keys(d).some(function (k) { return d[k] && d[k].length; }); }
  function anyAvail() { return months.some(hasAvail); }
  // آخر الشهر قد لا يبقى فيه يوم متاح: يفتح التقويم على أول شهر فيه موعد
  function toAvail() {
    if (st.date || hasAvail(months[st.month])) return;
    for (var i = 0; i < months.length; i++) if (hasAvail(months[i])) { st.month = i; st.focusDate = ''; return; }
  }

  /* ---------- رسم التقويم ---------- */
  function render() { renderCal(); renderSlots(); }
  function renderCal() {
    var o = months[st.month], days = daysOf(o), first = wd(o, 1), n = dim(o), h, c = 0, row;
    var focusIso = st.focusDate || st.date || firstAvail(o);
    h = '<div class="wf-cal-h"><button type="button" class="wf-nav" data-m="-1" aria-label="' + esc(t('prevMonth')) + '"' + (st.month === 0 ? ' disabled' : '') + '>' + WF.icon('left') + '</button>' +
      '<strong aria-live="polite">' + esc(S.months[o.m - 1]) + ' <bdi dir="ltr">' + o.y + '</bdi></strong>' +
      '<button type="button" class="wf-nav" data-m="1" aria-label="' + esc(t('nextMonth')) + '"' + (st.month === 1 ? ' disabled' : '') + '>' + WF.icon('right') + '</button></div>';
    h += '<table role="grid" aria-label="' + esc(S.months[o.m - 1] + ' ' + o.y) + '"><thead><tr>' + S.days.map(function (d, i) { return '<th scope="col" abbr="' + esc(d) + '"><span class="f">' + esc(d) + '</span><span class="s" aria-hidden="true">' + esc(S.daysS[i]) + '</span></th>'; }).join('') + '</tr></thead><tbody>';
    row = '<tr>';
    for (var i = 0; i < first; i++) { row += '<td></td>'; c++; }
    for (var d = 1; d <= n; d++) {
      var key = iso(o, d), ok = !!(days[key] && days[key].length), sel = key === st.date;
      row += '<td><button type="button" class="wf-day' + (ok ? ' ok' : '') + (sel ? ' sel' : '') + '" data-d="' + key + '" tabindex="' + (key === focusIso ? 0 : -1) + '" aria-pressed="' + sel + '"' + (ok ? '' : ' aria-disabled="true"') +
        ' aria-label="' + esc(WF.dateLabel(key) + (WF.rtl ? '، ' : ', ') + t(ok ? 'avail' : 'unavail')) + '"><bdi dir="ltr">' + d + '</bdi></button></td>';
      if (++c % 7 === 0) { h += row + '</tr>'; row = d < n ? '<tr>' : ''; }
    }
    if (row) { while (c % 7) { row += '<td></td>'; c++; } h += row + '</tr>'; }
    calBox.innerHTML = h + '</tbody></table><p class="wf-hint wf-kb" style="margin-top:8px">' + esc(t('calHint')) + '</p>';
    if (!$('.wf-day[tabindex="0"]', calBox)) { var b = $('.wf-day', calBox); if (b) b.tabIndex = 0; }
  }
  function firstAvail(o) { var days = daysOf(o), k = Object.keys(days).sort().filter(function (x) { return days[x] && days[x].length; })[0]; return k || iso(o, today.m === o.m ? today.d : 1); }

  function renderSlots() {
    var h = '';
    if (!st.dur) h = '<p class="wf-empty" role="status">' + esc(t('pickDur')) + '</p>';
    else if (st.state === 'load') h = '<p class="wf-empty" role="status"><span class="wf-sp" style="display:inline-block;vertical-align:middle;border-color:var(--line2);border-top-color:var(--accent);margin-inline-end:8px"></span>' + esc(t('slotsLoad')) + '</p>';
    else if (st.state === 'err') h = '<div class="wf-empty big" role="alert"><strong>' + esc(t('slotsErr')) + '</strong><button type="button" class="wf-btn sm" data-retry="1">' + esc(t('retry')) + '</button></div>';
    else if (!anyAvail()) h = '<div class="wf-empty big"><span class="wf-ico">' + WF.icon('cal') + '</span><strong>' + esc(t('noSlotsT')) + '</strong><span>' + esc(t('noSlotsD')) + '</span><a class="wf-btn pri sm" href="' + (WF.rtl ? '/request/' : '/en/request/') + '">' + esc(t('reqSvc')) + WF.icon('ne') + '</a></div>';
    else if (!st.date) h = '<p class="wf-empty">' + esc(t('pickDay')) + '</p>';
    else {
      var o = months[st.month], list = (daysOf(o)[st.date] || []), min = DUR_MIN[st.dur];
      h = '<fieldset id="times"><legend class="wf-lbl" style="margin-bottom:12px">' + esc(WF.dateLabel(st.date)) + '</legend><div class="wf-slot-g">' + list.map(function (x) {
        return '<label class="wf-card wf-slot' + (x === st.time ? ' sel' : '') + '"><input type="radio" name="time" value="' + x + '"' + (x === st.time ? ' checked' : '') + '><span>' + esc(WF.fmtTime(x) + ' ' + S.to + ' ' + WF.fmtTime(x + min)) + '</span></label>';
      }).join('') + '</div></fieldset>';
    }
    slotsBox.innerHTML = h;
  }

  /* ---------- أحداث التقويم والأوقات ---------- */
  function setMonth(i, focusIso) { st.month = i; st.focusDate = focusIso || ''; renderCal(); if (focusIso) { var b = $('[data-d="' + focusIso + '"]', calBox); if (b) b.focus(); } }
  function pickDate(key) {
    var o = months[st.month]; if (!(daysOf(o)[key] || []).length) return;
    st.date = key; st.time = 0; st.focusDate = key; render(); save();
    if (attempted) WF.setErr(whenEl, '');
    var b = $('[data-d="' + key + '"]', calBox); if (b) b.focus();
  }
  calBox.addEventListener('click', function (e) {
    var m = e.target.closest ? e.target.closest('[data-m]') : null;
    if (m) { var i = st.month + (+m.getAttribute('data-m')); if (i >= 0 && i < 2) setMonth(i); return; }
    var d = e.target.closest ? e.target.closest('[data-d]') : null;
    if (d) pickDate(d.getAttribute('data-d'));
  });
  calBox.addEventListener('keydown', function (e) {
    var d = e.target.getAttribute && e.target.getAttribute('data-d');
    if (!d) return;
    var k = e.key, step = 0, dx = WF.rtl ? -1 : 1;
    if (k === 'ArrowRight') step = dx; else if (k === 'ArrowLeft') step = -dx; else if (k === 'ArrowDown') step = 7; else if (k === 'ArrowUp') step = -7;
    else if (k === 'Home') step = -((wd(months[st.month], +d.slice(8))) % 7); else if (k === 'End') step = 6 - wd(months[st.month], +d.slice(8));
    else if (k === 'PageDown' || k === 'PageUp') {
      e.preventDefault(); var ni = st.month + (k === 'PageDown' ? 1 : -1);
      if (ni >= 0 && ni < 2) setMonth(ni, iso(months[ni], Math.min(+d.slice(8), dim(months[ni]))));
      return;
    } else if (k === 'Enter' || k === ' ') { e.preventDefault(); pickDate(d); return; } else return;
    e.preventDefault();
    var p = d.split('-').map(Number), nd = new Date(Date.UTC(p[0], p[1] - 1, p[2] + step)), key = nd.getUTCFullYear() + '-' + WF.fmt2(nd.getUTCMonth() + 1) + '-' + WF.fmt2(nd.getUTCDate());
    var mi = months.map(ym).indexOf(key.slice(0, 7));
    if (mi < 0) return;
    if (mi !== st.month) setMonth(mi, key); else { st.focusDate = key; $$('.wf-day', calBox).forEach(function (b) { b.tabIndex = b.getAttribute('data-d') === key ? 0 : -1; }); $('[data-d="' + key + '"]', calBox).focus(); }
  });
  slotsBox.addEventListener('change', function (e) {
    if (e.target.name === 'time') { st.time = +e.target.value; WF.syncCards(slotsBox); save(); if (attempted) WF.setErr(whenEl, ''); }
  });
  slotsBox.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-retry]')) loadSlots(); });
  $$('input[name=dur]', durEl).forEach(function (i) {
    i.addEventListener('change', function () {
      WF.syncCards(durEl); st.dur = i.value; st.date = ''; st.time = 0; loadSlots(); save();
    });
  });
  $$('input[name=topic]', topicEl).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards(topicEl); }); });
  $$('input[name=gender]', $('#gender')).forEach(function (i) { i.addEventListener('change', function () { WF.syncCards($('#gender')); }); });

  /* ---------- القواعد والمسودة ---------- */
  var rules = person.rules.concat([
    { ctl: topicEl, test: function () { return WF.checkedVal('topic', topicEl) ? '' : t('topic'); } },
    { ctl: noteEl, test: function () { return noteEl.value.trim().length < 10 ? t('note') : ''; } },
    { ctl: durEl, test: function () { return st.dur ? '' : t('dur'); } },
    { ctl: whenEl, focus: null, test: function () { return !st.dur || (st.date && st.time) ? '' : t('slot'); } },
    { ctl: consentEl, test: function () { return consentEl.checked ? '' : t('consent'); } }
  ]);
  /* الحقل «الموعد» يُركَّز على اليوم المحدد أو أول يوم في التقويم */
  rules[rules.length - 2].focus = { focus: function () { var b = $('.wf-day[tabindex="0"]', calBox) || $('.wf-day', calBox); if (b) b.focus(); } };
  WF.page.bindLive(rules, function () { return attempted; });

  function save() {
    var d = person.save();
    d.topic = WF.checkedVal('topic', topicEl); d.note = noteEl.value; d.dur = st.dur; d.date = st.date; d.time = st.time; d.consent = consentEl.checked;
    store.save(d);
  }
  form.addEventListener('input', WF.debounce(save, 300)); form.addEventListener('change', save);
  function restore() {
    var d = store.load();
    if (!d) return;
    person.load(d); noteEl.value = d.note || ''; consentEl.checked = !!d.consent;
    if (d.topic) WF.setChecked('topic', d.topic, topicEl);
    if (d.dur) { WF.setChecked('dur', d.dur, durEl); st.dur = d.dur; st.date = d.date || ''; st.time = d.time || 0; }
    $('#note-cnt').textContent = noteEl.value.length + ' / 1000';
  }

  /* ---------- الإرسال ---------- */
  var FIELD = { name: $('#name'), gender: $('#gender'), phone: $('#ph'), email: $('#email'), topic: topicEl, note: noteEl, dur: durEl, date: whenEl, time: whenEl, consent: consentEl };
  function serverError(r) {
    var d = r.data;
    if (r.status === 409 || d.code === 'slot_taken') {
      st.time = 0; st.date = ''; Object.keys(st.cache).forEach(function (k) { delete st.cache[k]; });
      WF.showAlert(banner, t('slotTaken')); loadSlots(); return;
    }
    var f = FIELD[d.field];
    if (f) { WF.setErr(f, WF.errText(r, 'banner')); WF.showAlert(banner, t('banner')); (f.tagName === 'FIELDSET' || f === whenEl ? $('input,button', f) || f : f).focus(); return; }
    WF.showAlert(banner, WF.errText(r));
  }
  form.addEventListener('submit', function (e) {
    e.preventDefault(); attempted = true;
    if (!WF.runRules(rules, null)) { $('.msg', banner).textContent = t('banner'); banner.hidden = false; return; }
    banner.hidden = true;
    var p = person.values(), body = { name: p.name, gender: p.gender, phone: p.phone, email: p.email, topic: WF.checkedVal('topic', topicEl), note: noteEl.value.trim(), dur: st.dur, date: st.date, time: st.time, consent: true, lang: WF.lang };
    body.idem = idem.next(JSON.stringify(body));
    WF.guard(sendBtn, status, function () { return WF.api('POST', { action: 'consult' }, body); }).then(function (r) {
      if (!r) return;
      if (!r.ok) return serverError(r);
      success(r.data, body, p);
    }, function (x) { WF.showAlert(banner, WF.failMsg(x)); });
  });
  function success(d, b, p) {
    store.clear(); idem.done();
    var min = DUR_MIN[b.dur], K = { s: S.durs.s, m: S.durs.m, l: S.durs.l }[b.dur], sep = WF.rtl ? '، ' : ', ';
    var when = WF.dateLabel(b.date) + sep + t('fromTo', { a: WF.fmtTime(b.time), b: WF.fmtTime(b.time + min) });
    form.hidden = true;
    WF.page.done($('#wf-done'), {
      title: t('doneCon'), sub: t('doneConSub'),
      rows: [[t('sumTopic'), S.topics[b.topic]], [t('sumName'), b.name], [t('sumPhone'), person.phone.get().intl, 'ltr'], [t('sumDur'), K[0] + sep + K[1]], [t('sumWhen'), when], [t('sumRef'), d.ref, 'ltr']],
      cta: [{ href: WF.trackUrl(d.ref, d.token), label: t('trackCon'), pri: true }, { href: S.homeUrl, label: t('backHome') }]
    });
    WF.announce(t('doneCon'));
  }

  restore(); WF.syncCards(topicEl); WF.syncCards(durEl); WF.syncCards($('#gender'));
  if (st.dur) loadSlots(); else render();
})();
