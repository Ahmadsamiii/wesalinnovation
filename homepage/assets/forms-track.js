/* وصال: صفحة التتبع (طلب خدمة أو استشارة أو رسالة) ووثيقة الطلب بمقاس A4. النوع يُحدَّد من رد الواجهة. */
(function () {
  'use strict';
  var WF = window.WF, $ = WF.$, esc = WF.esc, t = WF.t, S = WF.S;
  var root = $('#wf-track'), docRoot = $('#wf-doc'), params = new URLSearchParams(location.search);
  var ref = (params.get('ref') || '').trim(), token = (params.get('t') || params.get('token') || '').trim();
  var data = null, opened = false;
  var SEP = WF.rtl ? '، ' : ', ', DUR_MIN = { s: 20, m: 45, l: 120 };

  /* ---------- تنسيق ---------- */
  function riyadhParts(d) {
    var p = {};
    new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Riyadh', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: false }).formatToParts(d).forEach(function (x) { p[x.type] = x.value; });
    return { y: +p.year, m: +p.month, d: +p.day, h: (+p.hour) % 24, mi: +p.minute };
  }
  function fmtDate(iso) {
    var d = new Date(iso); if (isNaN(d)) return '';
    var p = riyadhParts(d); return p.d + ' ' + S.months[p.m - 1] + ' ' + p.y;
  }
  function fmtDateTime(iso) {
    var d = new Date(iso); if (isNaN(d)) return '';
    var p = riyadhParts(d); return fmtDate(iso) + SEP + WF.fmtTime(p.h * 60 + p.mi);
  }
  function pick(o, keys) { for (var i = 0; i < keys.length; i++) if (o && o[keys[i]] != null && o[keys[i]] !== '') return o[keys[i]]; return ''; }
  function mapv(map, v) { return map && map[v] ? map[v] : v; }
  function dur(v) { var d = S.durs[v]; return d ? d[0] + SEP + d[1] : v; }
  function when(sm) {
    var d = pick(sm, ['date', 'when']), tm = pick(sm, ['time']), du = pick(sm, ['dur']);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(d)) return d;
    var s = WF.dateLabel(d);
    if (tm !== '' && !isNaN(+tm)) s += SEP + t('fromTo', { a: WF.fmtTime(+tm), b: WF.fmtTime(+tm + (DUR_MIN[du] || 0)) });
    return s;
  }
  function loc(sm) {
    var c = pick(sm, ['country']), city = pick(sm, ['city']), name = S.countries[String(c).toLowerCase()] || c;
    return pick(sm, ['location', 'hq']) || (name ? name + (city ? SEP + city : '') : '');
  }
  function company(sm) {
    var a = pick(sm, ['company_ar']), e = pick(sm, ['company_en']);
    if (a || e) return WF.rtl ? [a, e].filter(Boolean).join(' | ') : [e, a].filter(Boolean).join(' | ');
    return pick(sm, ['company']);
  }
  function phoneV(v) { return v ? WF.phone.format(v) : ''; }

  function summaryRows(d) {
    var sm = d.summary || {}, K = t('tSumK'), r = [];
    var add = function (k, v, dir) { if (v !== '' && v != null) r.push([k, v, dir]); };
    var name = pick(sm, ['name', 'requester', 'sender']), sent = d.created_at ? fmtDate(d.created_at) : '';
    if (d.kind === 'request') {
      add(K.service, mapv(S.services, pick(sm, ['service', 'svc'])));
      add(K.name, name); add(K.company, company(sm)); add(K.loc, company(sm) ? loc(sm) : '');
      add(K.phone, phoneV(pick(sm, ['phone'])), 'ltr'); add(K.email, pick(sm, ['email']), 'ltr'); add(K.sent, sent);
    } else if (d.kind === 'consult') {
      add(K.topic, mapv(S.topics, pick(sm, ['topic']))); add(K.name, name); add(K.phone, phoneV(pick(sm, ['phone'])), 'ltr'); add(K.email, pick(sm, ['email']), 'ltr');
      add(K.dur, dur(pick(sm, ['dur']))); add(K.when, when(sm));
    } else {
      add(K.type, mapv(S.types, pick(sm, ['type']))); add(K.sender, name); add(K.phone, phoneV(pick(sm, ['phone'])), 'ltr'); add(K.email, pick(sm, ['email']), 'ltr'); add(K.sent, sent);
    }
    return r;
  }

  /* ---------- الأجزاء ---------- */
  function stageText(kind, key) {
    var o = kind === 'contact' && S.stageMsgContact[key] ? S.stageMsgContact[key] : S.stages[key];
    return o || [key, ''];
  }
  function stagesHtml(d) {
    return '<ol class="wf-tl">' + (d.stages || []).map(function (s, i) {
      var tx = stageText(d.kind, s.key), w = s.at ? fmtDateTime(s.at) : t(s.state === 'current' ? 'whenNow' : s.state === 'done' ? 'whenDone' : 'whenWait');
      var inner = s.state === 'done' ? WF.icon('check') : s.state === 'current' ? '<i></i>' : '<bdi dir="ltr">' + (i + 1) + '</bdi>';
      return '<li class="' + s.state + '"' + (s.state === 'current' ? ' aria-current="step"' : '') + '><div class="rail"><span class="wf-dot">' + inner + '</span><span class="wf-ln"></span></div>' +
        '<div class="tx"><strong>' + esc(tx[0]) + '</strong><span>' + esc(tx[1]) + '</span><small>' + esc(w) + '</small></div></li>';
    }).join('') + '</ol>';
  }
  function kv(rows) {
    return rows.map(function (r) { return '<div class="wf-kv"><span>' + esc(r[0]) + '</span><span dir="' + (r[2] || 'auto') + '">' + esc(r[1]) + '</span></div>'; }).join('');
  }
  function filesHtml(d) {
    if (!d.files || !d.files.length) return '';
    return '<h3 class="wf-lbl" style="margin-top:14px">' + esc(t('filesT')) + '</h3><ul class="wf-fl">' + d.files.map(function (f, i) {
      var href = '/api/company.php?action=download&ref=' + encodeURIComponent(ref) + '&token=' + encodeURIComponent(token) + '&n=' + (f.n != null ? f.n : i + 1);
      return '<li>' + WF.icon('file') + '<a href="' + href + '" download aria-label="' + esc(t('dlFile', { n: f.name })) + '">' + esc(f.name) + '</a><span class="wf-fs">' + esc(WF.fmtSize(f.size || 0)) + '</span></li>';
    }).join('') + '</ul>';
  }
  function helpHtml() {
    return '<section class="wf-helpbox" aria-label="' + esc(t('helpT')) + '"><img class="bgm" src="/homepage/assets/forms/mark-bg.png" alt="" aria-hidden="true"><h2>' + esc(t('helpT')) + '</h2><p>' + esc(t('helpD')) + '</p><div>' +
      '<span><small>' + esc(t('mobile')) + '</small><a href="tel:+966500039204">+966 50 003 9204</a></span><span><small>' + esc(t('mail')) + '</small><a href="mailto:info@wesalinnovation.sa">info@wesalinnovation.sa</a></span></div></section>';
  }
  function docCard() {
    return '<section class="wf-box" aria-label="' + esc(t('docT')) + '"><div class="wf-docbox"><div class="wf-thumb" aria-hidden="true"><span class="wf-bar" style="top:0"></span><img src="/homepage/assets/forms/logo-color.png" alt=""><b>' + esc(t('docTitle')) + '</b>' + WF.qrSvg(location.href) +
      '<span class="wf-bar" style="bottom:0"></span></div><div><h2>' + esc(t('docT')) + '</h2><p>' + esc(t('docD')) + '</p><div class="b">' +
      '<button type="button" class="wf-btn pri sm" data-doc="view">' + esc(t('docView')) + WF.icon('ne') + '</button><button type="button" class="wf-btn sm" data-doc="pdf">' + esc(t('docPdf')) + WF.icon('dl') + '</button></div></div></div></section>';
  }

  function renderTrack(d) {
    var kind = d.kind, stg = d.stages || [], cur = stg.filter(function (s) { return s.state === 'current'; })[0] || stg[stg.length - 1] || {};
    var title = t('trackKind')[kind] + ' <bdi dir="ltr">' + esc(d.ref || ref) + '</bdi>', side = '';
    side += '<section class="wf-box" aria-label="' + esc(t('trackSum')[kind]) + '"><h2>' + esc(t('trackSum')[kind]) + '</h2>' + kv(summaryRows(d)) + '</section>';
    if (kind === 'request' && d.text) side += '<section class="wf-box"><h2>' + esc(t('reqText')) + '</h2><p class="wf-txt">' + esc(d.text) + '</p></section>';
    if (kind === 'request') side += docCard();
    if (kind === 'consult' && d.text) side += '<section class="wf-box"><h2>' + esc(t('needTitle')) + '</h2><p class="wf-note">' + esc(t('needSub')) + '</p><p class="wf-txt">' + esc(d.text) + '</p><a class="wf-btn sm" href="' + (WF.rtl ? '/consult/' : '/en/consult/') + '">' + esc(t('newBook')) + '</a></section>';
    if (kind === 'contact') side += '<section class="wf-box"><h2>' + esc(t('msgTitle')) + '</h2><p class="wf-note">' + esc(t('msgSub')) + '</p><p class="wf-txt">' + esc(d.text || '') + '</p>' + filesHtml(d) + '<div style="margin-top:14px"><a class="wf-btn sm" href="' + (WF.rtl ? '/contact/' : '/en/contact/') + '">' + esc(t('newMsg')) + '</a></div></section>';
    if (kind === 'request' && d.files && d.files.length) side += '<section class="wf-box"><h2>' + esc(t('filesT')) + '</h2>' + filesHtml(d).replace(/<h3[^>]*>.*?<\/h3>/, '') + '</section>';
    side += helpHtml();
    var off = d.status === 'cancelled', st = off ? [t('cancelled'), ''] : stageText(kind, cur.key);
    root.innerHTML = '<div class="wf-tr-h"><h1 tabindex="-1">' + title + '</h1><span class="wf-badge' + (off ? ' off' : '') + '" role="status"><i></i>' + esc(st[0]) + '</span></div>' + (off ? '<p class="wf-cancel" role="status">' + esc(t('cancelledMsg')) + '</p>' : '') +
      '<div class="wf-tr"><section class="wf-tr-main" aria-label="' + esc(t('trackSecs')[kind]) + '"><h2>' + esc(t('trackSecs')[kind]) + '</h2>' + stagesHtml(d) + '</section><div class="wf-tr-side">' + side + '</div></div>';
    document.title = t('trackKind')[kind] + ' ' + (d.ref || ref) + ' | ' + document.title.split(' | ').pop();
  }
  function renderState(title, msg, retry) {
    root.innerHTML = '<div class="wf-state" role="alert"><h1 tabindex="-1">' + esc(title) + '</h1><p>' + esc(msg) + '</p><div class="wf-cta">' +
      (retry ? '<button type="button" class="wf-btn pri" data-retry="1">' + esc(t('trRetry')) + '</button>' : '') + '<a class="wf-btn" href="' + S.homeUrl + '">' + esc(t('backHome')) + '</a></div></div>';
    var h = $('h1', root); if (h) h.focus();
  }

  /* ---------- وثيقة A4 ---------- */
  function docHtml(d) {
    var sm = d.summary || {}, K = WF.rtl ? { no: 'رقم الطلب', svc: 'الخدمة', name: 'مقدّم الطلب', co: 'الشركة', hq: 'المقر', ph: 'رقم الجوال', em: 'البريد الإلكتروني', det: 'تفاصيل الطلب' } :
      { no: 'Request number', svc: 'Service', name: 'Requester', co: 'Company', hq: 'Headquarters', ph: 'Mobile number', em: 'Email', det: 'Request details' };
    var rows = [[K.no, d.ref || ref, 'ltr'], [K.svc, mapv(S.services, pick(sm, ['service', 'svc']))], [K.name, pick(sm, ['name', 'requester'])]];
    if (company(sm)) { rows.push([K.co, company(sm)]); if (loc(sm)) rows.push([K.hq, loc(sm)]); }
    rows.push([K.ph, phoneV(pick(sm, ['phone'])), 'ltr'], [K.em, pick(sm, ['email']), 'ltr'], [K.det, d.text || pick(sm, ['details'])]);
    var qr = WF.qrSvg(location.origin + WF.trackUrl(d.ref || ref, token));
    var ds = d.created_at ? fmtDate(d.created_at) : '', suffix = WF.rtl ? 'م' : '';
    return '<div class="wf-docwrap" id="wf-dw"><div class="wf-a4" id="wf-a4"><span class="bar" style="top:0"></span><span class="bar" style="bottom:0"></span>' +
      '<img class="lg" src="/homepage/assets/forms/logo-color.png" alt="' + esc(WF.rtl ? 'وصال الابتكار لتقنية المعلومات' : 'Wesal Innovation for Information Technology') + '">' +
      '<div class="qr"><div role="img" aria-label="' + esc(t('docQrAlt')) + '">' + qr + '</div><b dir="ltr">' + esc(d.ref || ref) + '</b></div>' +
      '<div class="bd"><div class="h"><h1>' + esc(t('docTitle')) + '</h1><span style="font-size:14px;color:#3d3862">' + esc(t('docDate', { d: ds + suffix })) + '</span></div>' +
      '<div class="tb">' + rows.filter(function (r) { return r[1] !== '' && r[1] != null; }).map(function (r) { return '<div><span class="k">' + esc(r[0]) + '</span><span class="v" dir="' + (r[2] || 'auto') + '">' + esc(r[1]) + '</span></div>'; }).join('') + '</div><p class="tx">' + esc(t('docNote')) + '</p></div>' +
      '<div class="ft"><div><span>' + esc(t('docAddr')) + '</span><span>' + esc(t('docCr')) + '<bdi dir="ltr">7055054287</bdi></span></div><div><bdi dir="ltr">+966 50 003 9204</bdi><bdi dir="ltr">info@wesalinnovation.sa</bdi></div></div></div></div>';
  }
  function fit() {
    var w = $('#wf-dw'), a = $('#wf-a4'); if (!w) return;
    var avail = Math.min(794, docRoot.clientWidth - 32), s = Math.max(0.3, Math.min(1, avail / 794));
    w.style.width = (794 * s) + 'px'; w.style.height = (1123 * s) + 'px'; a.style.transform = 'scale(' + s + ')';
  }
  function openDoc(print) {
    if (!data) return;
    docRoot.innerHTML = '<div class="wf-docbar"><button type="button" class="wf-btn sm" data-doc="back">' + esc(t('docBack')) + '</button><button type="button" class="wf-btn pri sm" data-doc="print">' + esc(t('docPrint')) + WF.icon('dl') + '</button></div>' + docHtml(data);
    root.hidden = true; docRoot.hidden = false; document.body.classList.add('wf-printing');
    if (location.hash !== '#doc') { history.pushState({ doc: 1 }, '', '#doc'); opened = true; }
    fit(); window.scrollTo(0, 0);
    var b = $('[data-doc=print]', docRoot); if (b) b.focus();
    if (print) (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 250); });
  }
  function closeDoc() {
    docRoot.hidden = true; root.hidden = false; document.body.classList.remove('wf-printing');
    var b = $('[data-doc=view]', root); if (b) b.focus();
  }
  docRoot.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-doc]') : null; if (!b) return;
    if (b.getAttribute('data-doc') === 'print') window.print();
    else if (opened) { opened = false; history.back(); } else { history.replaceState(null, '', location.pathname + location.search); closeDoc(); }
  });
  root.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-doc]') : null;
    if (b) openDoc(b.getAttribute('data-doc') === 'pdf');
    if (e.target.closest && e.target.closest('[data-retry]')) load();
  });
  window.addEventListener('popstate', function () { if (location.hash !== '#doc' && !docRoot.hidden) { opened = false; closeDoc(); } else if (location.hash === '#doc' && data && docRoot.hidden) openDoc(false); });
  window.addEventListener('resize', WF.debounce(fit, 100));
  window.addEventListener('afterprint', function () { /* يبقى عرض الوثيقة مفتوحًا */ });

  /* ---------- التحميل ---------- */
  function load() {
    if (!ref || !token) return renderState(t('trErrT'), t('trMissing'), false);
    root.innerHTML = '<div class="wf-load" role="status"><span class="wf-sp"></span>' + esc(t('loading')) + '</div>';
    WF.api('GET', { action: 'track', ref: ref, token: token, lang: WF.lang }).then(function (r) {
      if (!r.ok) return renderState(t('trErrT'), r.status === 404 ? t('trNotFound') : WF.errText(r), r.status !== 404);
      data = r.data; renderTrack(data);
      if (location.hash === '#doc' && data.kind === 'request') openDoc(false);
    }, function (e) { renderState(t('trErrT'), WF.failMsg(e), true); });
  }
  load();
})();
