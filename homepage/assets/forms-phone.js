/* وصال: حقل الجوال ومنتقي مفتاح الدولة. المنطق مأخوذ من لوحات التصميم المعتمدة. التحقق بـ libphonenumber-js (MIT) وله بديل جدولي. */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, esc = WF.esc, S = WF.S;
  var FLAGS = window.WF_FLAGS || {};
  var LPN = window.libphonenumber || null;
  var COUNTRIES = [["SA","966","المملكة العربية السعودية","Saudi Arabia",9,9,"^5"],["AE","971","الإمارات العربية المتحدة","United Arab Emirates",9,9,"^5"],["KW","965","الكويت","Kuwait",8,8,"^[569]"],["QA","974","قطر","Qatar",8,8,"^[3567]"],["BH","973","البحرين","Bahrain",8,8,"^[36]"],["OM","968","سلطنة عُمان","Oman",8,8,"^[79]"],["EG","20","مصر","Egypt",10,10,"^1"],["JO","962","الأردن","Jordan",9,9,"^7"],["IQ","964","العراق","Iraq",10,10,"^7"],["YE","967","اليمن","Yemen",9,9,"^7"],["SD","249","السودان","Sudan",9,9,"^[19]"],["SY","963","سوريا","Syria",9,9,"^9"],["LB","961","لبنان","Lebanon",7,8,"^[378]"],["PS","970","فلسطين","Palestine",9,9,"^5"],["MA","212","المغرب","Morocco",9,9,"^[67]"],["DZ","213","الجزائر","Algeria",9,9,"^[567]"],["TN","216","تونس","Tunisia",8,8,"^[2459]"],["LY","218","ليبيا","Libya",9,9,"^9"],["MR","222","موريتانيا","Mauritania",8,8,"^[234]"],["SO","252","الصومال","Somalia",7,9,"^[1-9]"],["DJ","253","جيبوتي","Djibouti",8,8,"^7"],["KM","269","جزر القمر","Comoros",7,7,"^3"],["TR","90","تركيا","Turkey",10,10,"^5"],["PK","92","باكستان","Pakistan",10,10,"^3"],["IN","91","الهند","India",10,10,"^[6-9]"],["BD","880","بنغلاديش","Bangladesh",10,10,"^1"],["PH","63","الفلبين","Philippines",10,10,"^9"],["ID","62","إندونيسيا","Indonesia",9,12,"^8"],["LK","94","سريلانكا","Sri Lanka",9,9,"^7"],["NP","977","نيبال","Nepal",10,10,"^9"],["ET","251","إثيوبيا","Ethiopia",9,9,"^[79]"],["KE","254","كينيا","Kenya",9,9,"^[17]"],["GB","44","المملكة المتحدة","United Kingdom",10,10,"^7"],["US","1","الولايات المتحدة","United States",10,10,"^[2-9]"],["CA","1","كندا","Canada",10,10,"^[2-9]"],["FR","33","فرنسا","France",9,9,"^[67]"],["DE","49","ألمانيا","Germany",10,11,"^1"],["CN","86","الصين","China",11,11,"^1"],["MY","60","ماليزيا","Malaysia",9,10,"^1"],["IR","98","إيران","Iran",10,10,"^9"]].map(function (c) {
    return { id: c[0], dial: c[1], ar: c[2], en: c[3], min: c[4], max: c[5], lead: new RegExp(c[6]) };
  });
  function byId(id) { return COUNTRIES.filter(function (c) { return c.id === id; })[0] || COUNTRIES[0]; }
  function cname(c) { return WF.lang === 'ar' ? c.ar : c.en; }
  function fold(s) { return WF.toLatin(s).toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[+\s]/g, ''); }

  /* يقرأ ما كتبه الزائر: مفتاح دولي (+ أو 00) أو رقم محلي بصفر أو بدونه */
  function parsePhone(raw, cur, manual) {
    var s = WF.toLatin(raw).trim(), digits = s.replace(/\D/g, '');
    if (s.charAt(0) === '+' || digits.indexOf('00') === 0) {
      var d = s.charAt(0) === '+' ? digits : digits.slice(2);
      var hits = COUNTRIES.filter(function (x) { return d.indexOf(x.dial) === 0; });
      var c = hits.filter(function (x) { return x.id === cur; })[0] || hits[0];
      if (c) return { id: c.id, nat: d.slice(c.dial.length).replace(/^0/, ''), via: 'intl' };
      return { id: null, nat: '', via: 'intl', pending: d.length < 3, unknown: d.length >= 3 };
    }
    var nat = digits.replace(/^0/, '');
    /* مفتاح اختاره الزائر يدويًا يبقى، إلا إذا بدأ الرقم بـ 05 صراحة وليس المفتاح إماراتيًا (الإمارات تستعمل 05 محليًا) */
    if (manual && cur !== 'SA' && cur !== 'AE' && /^05\d/.test(digits)) return { id: 'SA', nat: nat, via: 'auto', switched: true };
    if (manual) return { id: cur, nat: nat, via: 'manual' };
    if (/^0?5/.test(digits)) return { id: 'SA', nat: nat, via: 'auto' };
    if (/^01/.test(digits)) return { id: 'EG', nat: nat, via: 'auto' };
    return { id: cur, nat: nat, via: 'kept' };
  }
  function check(id, nat) {
    var c = byId(id), p = null;
    if (!nat) return { state: 'empty' };
    if (LPN) { try { p = LPN.parsePhoneNumberFromString(nat, id); } catch (e) { p = null; } }
    if (p && p.isValid()) return { state: 'ok', e164: p.number, intl: p.formatInternational() };
    if (nat.length > c.max) return { state: 'long' };
    if (nat.length < c.min) return { state: 'short' };
    if (!LPN && c.lead.test(nat)) return { state: 'ok', e164: '+' + c.dial + nat };
    return { state: 'bad' };
  }
  function fmtNat(nat) {
    var n = nat.length;
    if (n === 9) return nat.slice(0, 2) + ' ' + nat.slice(2, 5) + ' ' + nat.slice(5);
    if (n === 10) return nat.slice(0, 3) + ' ' + nat.slice(3, 6) + ' ' + nat.slice(6);
    if (n === 11) return nat.slice(0, 3) + ' ' + nat.slice(3, 7) + ' ' + nat.slice(7);
    if (n === 8) return nat.slice(0, 4) + ' ' + nat.slice(4);
    return nat;
  }
  function formatE164(e164) {
    if (LPN && e164) { try { var p = LPN.parsePhoneNumberFromString(e164); if (p) return p.formatInternational(); } catch (e) { /* يُعرض كما هو */ } }
    return e164 || '';
  }

  /* root: العنصر الذي يحوي #id-cc و#id (الإدخال) و#id-h (التلميح) و#id-e (الخطأ) */
  function mount(id, onChange) {
    var btn = $('#' + id + '-cc'), input = $('#' + id), hint = $('#' + id + '-h'), err = $('#' + id + '-e'), row = btn.parentNode;
    var st = { cc: 'SA', manual: false }, pop = null, q = '';

    function cur() {
      var r = parsePhone(input.value, st.cc, st.manual), cid = r.id || st.cc;
      var chk = r.id ? check(cid, r.nat) : { state: r.unknown ? 'unknown' : 'pending' };
      return { r: r, cid: cid, chk: chk };
    }
    function paint() {
      var c = byId(st.cc);
      $('img', btn).src = FLAGS[st.cc] || ''; $('bdi', btn).textContent = '+' + c.dial;
      btn.setAttribute('aria-label', WF.t('ccLabel') + ': ' + cname(c) + ' +' + c.dial);
      hint.textContent = input.value.trim() ? '' : WF.t('phHint');
    }
    function message(c) {
      var s = c.chk.state;
      if (s === 'ok') return '';
      return WF.t(s === 'empty' || s === 'pending' ? 'phEmpty' : s === 'unknown' ? 'phUnknown' : s === 'short' ? 'phShort' : 'phBad');
    }
    function onInput() {
      var raw = input.value, p = parsePhone(raw, st.cc, st.manual);
      if (p.id) st.cc = p.id;
      if (p.switched) st.manual = false;
      if (p.via === 'intl' && p.id) { input.value = p.nat; st.manual = true; } else input.value = WF.toLatin(raw);
      if (!raw.trim()) st.manual = false;
      paint(); if (p.switched) { hint.textContent = WF.t('phSwitched'); WF.announce(WF.t('phSwitched')); }
      if (onChange) onChange();
    }
    input.addEventListener('input', onInput);

    function items() { return COUNTRIES.filter(function (c) { var f = fold(q); return !f || fold(c.ar).indexOf(f) >= 0 || fold(c.en).indexOf(f) >= 0 || c.dial.indexOf(f) === 0 || c.id.toLowerCase().indexOf(f) === 0; }); }
    function renderList() {
      var hits = items(), ul = $('ul', pop);
      ul.innerHTML = hits.map(function (c) {
        return '<li role="none"><button type="button" role="option" tabindex="-1" data-id="' + c.id + '" aria-selected="' + (c.id === st.cc) + '"><img class="wf-flag" alt="" src="' + FLAGS[c.id] + '"><span>' + esc(cname(c)) + '</span><bdi dir="ltr">+' + c.dial + '</bdi></button></li>';
      }).join('');
      $('.none', pop).hidden = hits.length > 0;
    }
    function close(refocus) {
      if (!pop) return;
      pop.parentNode.removeChild(pop); pop = null; q = '';
      btn.setAttribute('aria-expanded', 'false');
      D.removeEventListener('pointerdown', outside, true);
      if (refocus) btn.focus();
    }
    var D = document;
    function outside(e) { if (pop && !pop.contains(e.target) && !btn.contains(e.target)) close(false); }
    function pick(cid) { st.cc = cid; st.manual = true; close(true); paint(); if (onChange) onChange(); }
    function opts() { return WF.$$('[role=option]', pop); }
    function move(from, dir) {
      var o = opts(), i = o.indexOf(from) + dir;
      if (i >= 0 && i < o.length) o[i].focus(); else if (i < 0) $('input', pop).focus();
    }
    function open() {
      pop = D.createElement('div');
      pop.className = 'wf-pop'; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', WF.t('ccLabel'));
      pop.innerHTML = '<input class="wf-in" type="search" autocomplete="off" placeholder="' + esc(WF.t('ccSearch')) + '" aria-label="' + esc(WF.t('ccSearch')) + '">' +
        '<ul class="wf-list" role="listbox" aria-label="' + esc(WF.t('ccLabel')) + '"></ul><span class="wf-hint none" role="status" hidden style="padding:6px 12px">' + esc(WF.t('ccNone')) + '</span>';
      row.appendChild(pop); btn.setAttribute('aria-expanded', 'true');
      renderList();
      var s = $('input', pop);
      s.addEventListener('input', function () { q = s.value; renderList(); });
      pop.addEventListener('click', function (e) { var b = e.target.closest ? e.target.closest('[role=option]') : null; if (b) pick(b.getAttribute('data-id')); });
      pop.addEventListener('keydown', function (e) {
        var k = e.key, tgt = e.target, isOpt = tgt.getAttribute && tgt.getAttribute('role') === 'option';
        if (k === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); }
        else if (k === 'ArrowDown') { e.preventDefault(); if (isOpt) move(tgt, 1); else if (opts()[0]) opts()[0].focus(); }
        else if (k === 'ArrowUp') { e.preventDefault(); if (isOpt) move(tgt, -1); }
        else if (k === 'Home' && isOpt) { e.preventDefault(); opts()[0].focus(); }
        else if (k === 'End' && isOpt) { e.preventDefault(); opts()[opts().length - 1].focus(); }
        else if (k === 'Enter' && !isOpt) { e.preventDefault(); var h = items()[0]; if (h) pick(h.id); }
        else if (k === 'Tab') close(false);
      });
      D.addEventListener('pointerdown', outside, true);
      var sel = $('[aria-selected=true]', pop);
      s.focus();
      if (sel && sel.scrollIntoView) { try { sel.scrollIntoView({ block: 'nearest' }); } catch (e) { /* قديم */ } }
    }
    btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false');
    btn.addEventListener('click', function () { if (pop) close(true); else open(); });
    btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown' && !pop) { e.preventDefault(); open(); } });
    paint();

    return {
      input: input,
      /* يعيد {ok, e164, intl, msg} */
      get: function () { var c = cur(), m = message(c); return { ok: c.chk.state === 'ok', e164: c.chk.e164 || '', intl: c.chk.intl || ('+' + byId(c.cid).dial + ' ' + fmtNat(c.r.nat)), msg: m }; },
      test: function () { return cur().chk.state === 'ok' ? '' : message(cur()); },
      set: function (raw, cc, manual) { st.cc = cc || 'SA'; st.manual = !!manual; input.value = raw || ''; paint(); },
      state: function () { return { raw: input.value, cc: st.cc, manual: st.manual }; }
    };
  }
  WF.phone = { mount: mount, format: formatE164 };
})();
