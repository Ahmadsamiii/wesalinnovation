/* محفل: حركة الدخول والتفاعل لكل الصفحات، مع assets/css/motion.css.
   لا يُخفى أي نص بانتظار السكربت: العنصر ظاهر أصلًا، وحركته تبدأ لحظة دخوله الشاشة
   (Web Animations)، فلا يضيع شيء عند تعطل السكربت أو الطباعة أو لقطة الصفحة كاملة. */
(function () {
  'use strict';
  var d = document, root = d.documentElement, app = d.getElementById('app');
  var mq = window.matchMedia ? matchMedia('(prefers-reduced-motion:reduce)') : { matches: false };
  var EASE = 'cubic-bezier(.2,.7,.2,1)', T1 = 160, T2 = 240, T3 = 480, STEP = 50, MAX = 6;
  var can = !!(window.IntersectionObserver && window.MutationObserver && window.WeakSet && Element.prototype.animate);
  /* لقطة صفحة كاملة تكبّر النافذة: لا حركة فيها */
  function calm() { return mq.matches || !can || window.innerHeight > 2200; }

  /* زر إيقاف أشكال أول الصفحة */
  var MO = window.MFMotion = {
    paused: false,
    calm: calm,
    set: function (p, keep) {
      MO.paused = p;
      root.classList.toggle('mo-paused', p);
      if (keep) try { localStorage.setItem('wesal-motion', p ? 'off' : 'on'); } catch (e) {}
    },
    /* ينفّذ fn مرة واحدة حين يظهر العنصر، ولا ينفّذه مع تقليل الحركة */
    onSeen: function (sel, fn) {
      var el = d.querySelector(sel);
      if (!el || calm()) return;
      var io = new IntersectionObserver(function (l) {
        if (l.some(function (e) { return e.isIntersecting; })) { io.disconnect(); if (!calm()) fn(el); }
      }, { threshold: 0.35 });
      io.observe(el);
    }
  };
  try { MO.set(localStorage.getItem('wesal-motion') === 'off'); } catch (e) {}
  window.dispatchEvent(new Event('mfmotion')); /* الصفحة الرئيسية تنتظره لتبدأ عروضها */
  if (!app || !can) return;

  function play(el, kf, o) {
    try { return el.animate(kf, Object.assign({ duration: T2, easing: EASE, fill: 'backwards' }, o)); } catch (e) { return null; }
  }
  function rise(el, i) {
    play(el, [{ opacity: 0, translate: '0 14px' }, { opacity: 1, translate: '0 0' }], { duration: T3, delay: Math.min(i, MAX - 1) * STEP });
  }

  /* ---- الدخول: مرة لكل عنصر، والأشقاء بالتتابع ---- */
  var ITEMS = '.ft,.st,.ev,.pc,.cu,.hc,.adc,.sx>.c>.eb,.sx>.c>h2,.sx>.c>.t,.sx .tb,.sx .tabs,.two>.col,.two>div:not(.ht):not(.hmw),.js,.ftr1>*,.two>main>*,.two>aside,.doc>*,.pks>*,.fm0>section';
  var seen = new WeakSet();
  function stagger(list) {
    var by = new Map();
    list.forEach(function (el) { var n = by.get(el.parentNode) || 0; by.set(el.parentNode, n + 1); rise(el, n); });
  }
  var io = new IntersectionObserver(function (l) {
    var go = [];
    l.forEach(function (e) { if (e.isIntersecting) { io.unobserve(e.target); go.push(e.target); } });
    if (go.length && !calm()) stagger(go);
  });
  function scan(scope, first) {
    var now = [], els = Array.prototype.slice.call(scope.querySelectorAll(ITEMS));
    if (scope !== app && scope.matches(ITEMS)) els.unshift(scope);
    els.forEach(function (el) {
      if (seen.has(el)) return;
      for (var p = el.parentNode; p && p !== app; p = p.parentNode) if (seen.has(p)) { seen.add(el); return; }
      seen.add(el);
      var r = el.getBoundingClientRect();
      if (r.top < window.innerHeight && r.bottom > 0) { if (!first) now.push(el); } else io.observe(el);
    });
    if (now.length && !calm()) stagger(now);
  }
  scan(app, true);

  /* ---- رحلة الزائر: تُعرض مرة عند الوصول إليها ---- */
  MO.onSeen('.jr', function (el) { el.setAttribute('data-on', ''); });

  /* ---- الأرقام تعد مرة ---- */
  Array.prototype.forEach.call(app.querySelectorAll('[data-count]'), function (el) {
    var to = +el.getAttribute('data-count'), end = el.textContent;
    var o = new IntersectionObserver(function (l) {
      if (!l[0].isIntersecting) return;
      o.disconnect();
      if (calm()) return;
      var t0 = 0;
      el.__hold = true;
      requestAnimationFrame(function step(t) {
        t0 = t0 || t;
        var p = Math.min((t - t0) / 900, 1);
        if (p < 1) {
          el.textContent = (el.getAttribute('data-pre') || '') + Math.round(to * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US') + (el.getAttribute('data-suf') || '');
          requestAnimationFrame(step);
        } else { el.textContent = end; el.__hold = false; }
      });
    }, { threshold: 0.6 });
    o.observe(el);
  });

  /* ---- ما يتغير بعد التفاعل ---- */
  new MutationObserver(function (list) {
    var off = null, on = null, sums = [];
    list.forEach(function (m) {
      var t = m.target;
      if (m.type === 'childList') {
        Array.prototype.forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1 && n.isConnected) scan(n, false); });
        return;
      }
      if (m.type === 'characterData') {
        var s = t.parentElement && t.parentElement.closest('[data-sum]');
        if (s && m.oldValue !== t.data && sums.indexOf(s) < 0) sums.push(s);
        return;
      }
      var v = t.getAttribute('aria-pressed');
      if (v === m.oldValue) return;
      if (v === 'true') on = t; else if (m.oldValue === 'true') off = t;
    });
    if (calm()) return;
    sums.forEach(function (s) { play(s, [{ opacity: 0.35, translate: '0 5px' }, { opacity: 1, translate: '0 0' }]); });
    var g = on && on.closest('.sg');
    if (!g || !off || off.parentNode !== g) return;
    var a = off.getBoundingClientRect(), b = on.getBoundingClientRect();
    play(on, [{ transform: 'translate(' + (a.left - b.left) + 'px,' + (a.top - b.top) + 'px)' }, { transform: 'none' }], { pseudoElement: '::before' });
    var pane = g.getAttribute('data-pane'), box = pane && d.querySelector(pane);
    if (box) play(box, [{ opacity: 0, translate: '0 8px' }, { opacity: 1, translate: '0 0' }]);
  }).observe(app, { subtree: true, childList: true, characterData: true, characterDataOldValue: true, attributes: true, attributeOldValue: true, attributeFilter: ['aria-pressed'] });

  /* ---- الأقسام القابلة للطي ---- */
  app.addEventListener('click', function (e) {
    var sum = e.target.closest && e.target.closest('summary'), box = sum && sum.parentNode;
    if (!box || box.localName !== 'details' || e.target.closest('.nfi') || calm()) return;
    var pane = sum.nextElementSibling;
    if (!pane || !pane.classList.contains('adw')) return;
    e.preventDefault();
    if (box.__mo) { box.__mo.cancel(); box.__mo = null; }
    var open = !box.open || box.hasAttribute('data-shut');
    box.removeAttribute('data-shut');
    var shut = { gridTemplateRows: '0fr', opacity: 0 }, full = { gridTemplateRows: '1fr', opacity: 1 };
    if (open) { box.open = true; box.__mo = play(pane, [shut, full]); return; }
    box.setAttribute('data-shut', '');
    var an = box.__mo = play(pane, [full, shut], { fill: 'both' });
    var done = function () { box.open = false; box.removeAttribute('data-shut'); };
    if (!an) { done(); return; }
    an.onfinish = function () { done(); an.cancel(); box.__mo = null; };
  });

  /* لا رسم خارج الشاشة، والطباعة على الوضع النهائي */
  d.addEventListener('visibilitychange', function () { root.classList.toggle('mo-off', d.hidden); });
  window.addEventListener('beforeprint', function () {
    if (d.getAnimations) d.getAnimations().forEach(function (a) { try { a.finish(); } catch (e) { a.cancel(); } });
  });
})();
