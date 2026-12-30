/* Wesal Innovation home page behaviour (Arabic + English). Progressive enhancement:
   without this file the page stays fully readable (accordion panels are shown by <noscript>). */
(function () {
  'use strict';
  window.HP_READY = true;
  var d = document, root = d.documentElement, win = window;
  var $ = function (s, c) { return (c || d).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || d).querySelectorAll(s)); };
  function store(k, v) {
    try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; }
    return null;
  }

  /* ---- language switch: remember the explicit choice ---- */
  var langBtn = $('#langBtn');
  if (langBtn) langBtn.addEventListener('click', function () { store('wesal-lang', langBtn.getAttribute('data-lang')); });

  /* ---- pause button for the endless background motion ---- */
  var moBtn = $('#moBtn');
  function setPaused(p, persist) {
    root.classList.toggle('mo-paused', p);
    if (moBtn) {
      moBtn.setAttribute('aria-pressed', p ? 'true' : 'false');
      moBtn.textContent = moBtn.getAttribute(p ? 'data-on' : 'data-off');
    }
    if (persist) store('wesal-motion', p ? 'off' : 'on');
  }
  setPaused(root.classList.contains('mo-paused'), false);
  if (moBtn) moBtn.addEventListener('click', function () { setPaused(!root.classList.contains('mo-paused'), true); });
  d.addEventListener('visibilitychange', function () { root.classList.toggle('mo-hidden', d.hidden); });

  /* ---- header: bar on top, floating pill after a little scrolling ---- */
  var hdr = $('#hdr');
  var ticking = false;
  function onScroll() {
    ticking = false;
    hdr.classList.toggle('is-pill', win.scrollY > 40 && !root.classList.contains('menu-open'));
  }
  win.addEventListener('scroll', function () { if (!ticking) { ticking = true; win.requestAnimationFrame(onScroll); } }, { passive: true });
  onScroll();

  /* ---- mobile menu: opens a panel, closes on Esc / outside click / link, traps focus ---- */
  var menuBtn = $('#menuBtn'), panel = $('#menuPanel');
  var menuMQ = win.matchMedia('(max-width:959px)');
  var inertEls = [$('.skip'), $('#main'), $('.foot')];
  function setInert(on) {
    inertEls.forEach(function (el) { if (el) { if (on) el.setAttribute('inert', ''); else el.removeAttribute('inert'); } });
  }
  function menuOpen() { return !panel.hidden; }
  function setMenu(open, restore) {
    if (open === menuOpen()) return;
    panel.hidden = !open;
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    menuBtn.setAttribute('aria-label', menuBtn.getAttribute(open ? 'data-close' : 'data-open'));
    root.classList.toggle('menu-open', open);
    setInert(open);
    onScroll();
    if (open) { var first = $('a', panel); if (first) first.focus(); }
    else if (restore) menuBtn.focus();
  }
  function trapOrder() {
    /* visual order while the menu is open: brand, language, menu button, then the panel links */
    return [$('.brand'), langBtn, menuBtn].concat($$('a[href]', panel)).filter(function (el) { return el && el.getClientRects().length; });
  }
  if (menuBtn && panel) {
    menuBtn.addEventListener('click', function () { setMenu(!menuOpen(), true); });
    panel.addEventListener('click', function (e) {
      if (e.target === panel) setMenu(false, true);
      else if (e.target.closest('a')) setMenu(false, false);
    });
    d.addEventListener('keydown', function (e) {
      if (!menuOpen()) return;
      if (e.key === 'Escape') { e.preventDefault(); setMenu(false, true); return; }
      if (e.key !== 'Tab') return;
      var order = trapOrder(), i = order.indexOf(d.activeElement);
      if (e.shiftKey && i <= 0) { e.preventDefault(); order[order.length - 1].focus(); }
      else if (!e.shiftKey && i === order.length - 1) { e.preventDefault(); order[0].focus(); }
    });
    var onMQ = function () { if (!menuMQ.matches) setMenu(false, false); };
    if (menuMQ.addEventListener) menuMQ.addEventListener('change', onMQ); else menuMQ.addListener(onMQ);
  }

  /* ---- motion: text is always in the page; the movement starts only when an element comes into view ---- */
  var still = win.matchMedia('(prefers-reduced-motion:reduce)'), EASE = 'cubic-bezier(.2,.7,.2,1)';
  function calm() { return still.matches || !Element.prototype.animate || win.innerHeight > 2200; }
  function rise(el, i) {
    el.animate([{ opacity: 0, translate: '0 14px' }, { opacity: 1, translate: '0 0' }],
      { duration: 480, delay: Math.min(i, 5) * 50, easing: EASE, fill: 'backwards' });
  }
  if (win.IntersectionObserver) {
    var io = new IntersectionObserver(function (list) {
      var seen = list.filter(function (e) { return e.isIntersecting; });
      seen.forEach(function (e, i) { io.unobserve(e.target); if (!calm()) rise(e.target, i); });
    });
    $$('.rv,.svc .row,.faqi').forEach(function (el) { if (el.getBoundingClientRect().top > win.innerHeight) io.observe(el); });
  }
  function unfold(pane) {
    if (calm()) return;
    var h = pane.offsetHeight, s = win.getComputedStyle(pane);
    pane.animate([{ height: 0, paddingTop: 0, paddingBottom: 0, opacity: 0, overflow: 'clip' },
      { height: h + 'px', paddingTop: s.paddingTop, paddingBottom: s.paddingBottom, opacity: 1, overflow: 'clip' }], { duration: 240, easing: EASE });
  }

  /* ---- accordions ---- */
  function setRow(btn, open) {
    var box = btn.closest('.row, .faqi'), pane = d.getElementById(btn.getAttribute('aria-controls'));
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    box.classList.toggle('is-open', open);
    if (!pane || pane.hidden === !open) return;
    pane.hidden = !open;
    if (open) unfold(pane);
  }
  /* services: exactly one row stays open, so the open header is aria-disabled (WAI-ARIA APG) */
  var svcBtns = $$('.rowbtn');
  function openService(i) {
    svcBtns.forEach(function (b, k) {
      setRow(b, k === i);
      if (k === i) b.setAttribute('aria-disabled', 'true'); else b.removeAttribute('aria-disabled');
    });
  }
  svcBtns.forEach(function (b, i) { b.addEventListener('click', function () { openService(i); }); });
  $$('[data-svc]').forEach(function (a) {
    a.addEventListener('click', function () { openService(+a.getAttribute('data-svc')); });
  });
  /* FAQ: any number open; arrow keys, Home and End move between questions */
  var faqBtns = $$('.faqbtn');
  faqBtns.forEach(function (b, i) {
    b.addEventListener('click', function () { setRow(b, b.getAttribute('aria-expanded') !== 'true'); });
    b.addEventListener('keydown', function (e) {
      var to = { ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: faqBtns.length - 1 }[e.key];
      if (to === undefined) return;
      e.preventDefault();
      faqBtns[(to + faqBtns.length) % faqBtns.length].focus();
    });
  });
})();
