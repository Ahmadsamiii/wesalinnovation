/* مشغّل خفيف لقوالب صفحة محفل.
   يقرأ القالب من <script type="text/x-dc-template">، ويحسب القيم من صنف Component،
   ثم يحدّث العناصر الحية في مكانها. لا يستعمل eval ولا new Function،
   فيعمل مع سياسة الأمان (CSP) في الموقع. */
(function () {
  'use strict';

  var HOLE = /\{\{\s*([^}]+?)\s*\}\}/g;
  var WHOLE = /^\s*\{\{\s*([^}]+?)\s*\}\}\s*$/;
  var EVENTS = { onclick: 'click', oninput: 'input', onsubmit: 'submit' };

  function DCLogic(props) {
    this.props = props || {};
    this.state = {};
    this.__queued = false;
  }
  DCLogic.prototype.setState = function (patch) {
    var next = {}, k, cur = this.state;
    for (k in cur) next[k] = cur[k];
    var up = typeof patch === 'function' ? patch(cur) : patch;
    for (k in up) next[k] = up[k];
    this.state = next;
    if (this.__rt) this.__rt.schedule();
  };
  window.DCLogic = DCLogic;

  function lookup(ctx, path) {
    path = path.trim();
    if (path === 'true') return true;
    if (path === 'false') return false;
    var parts = path.split('.'), v = ctx;
    for (var i = 0; i < parts.length; i++) {
      if (v == null) return undefined;
      v = v[parts[i]];
    }
    return v;
  }

  function str(v) { return v == null || v === false ? '' : String(v); }

  function interp(text, ctx) {
    return text.replace(HOLE, function (_, p) { return str(lookup(ctx, p)); });
  }

  function value(text, ctx) {
    var m = WHOLE.exec(text);
    return m ? lookup(ctx, m[1]) : interp(text, ctx);
  }

  function build(node, ctx, out) {
    if (node.nodeType === 3) {
      out.appendChild(document.createTextNode(node.nodeValue.indexOf('{{') < 0 ? node.nodeValue : interp(node.nodeValue, ctx)));
      return;
    }
    if (node.nodeType !== 1) return;
    var tag = node.localName, i, child;
    if (tag === 'sc-if') {
      if (value(node.getAttribute('value') || '', ctx)) for (child = node.firstChild; child; child = child.nextSibling) build(child, ctx, out);
      return;
    }
    if (tag === 'sc-for') {
      var list = value(node.getAttribute('list') || '', ctx) || [], as = node.getAttribute('as') || 'item';
      for (i = 0; i < list.length; i++) {
        var sub = Object.create(ctx);
        sub[as] = list[i];
        for (child = node.firstChild; child; child = child.nextSibling) build(child, sub, out);
      }
      return;
    }
    var el = document.createElementNS(node.namespaceURI, tag), attrs = node.attributes, opts = null;
    for (i = 0; i < attrs.length; i++) {
      var name = attrs[i].name, raw = attrs[i].value;
      if (name.indexOf('hint-') === 0) continue;
      /* قائمة اختيار تُبنى من مصفوفة [{value,label}]، لأن المتصفح يهمل وسوم sc-for داخل select */
      if (name === 'options' && tag === 'select') { opts = value(raw, ctx); continue; }
      if (EVENTS[name]) {
        var fn = value(raw, ctx);
        if (typeof fn === 'function') { (el.__h || (el.__h = {}))[EVENTS[name]] = fn; }
        continue;
      }
      var v = raw.indexOf('{{') < 0 ? raw : value(raw, ctx);
      if (v === false || v == null) {
        if (name.indexOf('aria-') === 0 || name.indexOf('data-') === 0) el.setAttribute(name, 'false');
        continue;
      }
      el.setAttribute(name, v === true ? (name.indexOf('aria-') === 0 || name.indexOf('data-') === 0 ? 'true' : '') : String(v));
    }
    for (child = node.firstChild; child; child = child.nextSibling) build(child, ctx, el);
    if (opts && opts.length) {
      for (i = 0; i < opts.length; i++) {
        var op = document.createElementNS(node.namespaceURI, 'option');
        op.setAttribute('value', String(opts[i].value));
        op.appendChild(document.createTextNode(String(opts[i].label)));
        el.appendChild(op);
      }
    }
    if (tag === 'select' && el.hasAttribute('value')) el.value = el.getAttribute('value');
    out.appendChild(el);
  }

  function same(a, b) {
    return a.nodeType === b.nodeType && (a.nodeType !== 1 || (a.localName === b.localName && a.namespaceURI === b.namespaceURI));
  }

  function syncEl(live, fresh) {
    if (live.__hold) return; /* رقم يعد الآن في motion.js */
    var i, a, n, keep = ' ' + (live.getAttribute('data-keep') || '') + ' ';
    /* سمات يغيّرها المستخدم (مثل open في details وaria-expanded) تُسمّى في data-keep فلا تُعاد عند كل رسم */
    for (i = live.attributes.length - 1; i >= 0; i--) {
      n = live.attributes[i].name;
      if (keep.indexOf(' ' + n + ' ') >= 0) continue;
      if (!fresh.hasAttribute(n)) live.removeAttribute(n);
    }
    for (i = 0; i < fresh.attributes.length; i++) {
      a = fresh.attributes[i];
      if (keep.indexOf(' ' + a.name + ' ') >= 0) continue; /* حالة المستخدم لا يغيّرها الرسم أبدًا، فلا تعود البطاقة المغلقة فتُفتح */
      if (live.getAttribute(a.name) !== a.value) live.setAttribute(a.name, a.value);
    }
    live.__h = fresh.__h;
    if (live.localName === 'input' && fresh.hasAttribute('value') && live.value !== fresh.getAttribute('value')) live.value = fresh.getAttribute('value');
    morph(live, fresh);
    if (live.localName === 'select' && fresh.hasAttribute('value') && live.value !== fresh.getAttribute('value')) live.value = fresh.getAttribute('value');
  }

  function morph(liveP, freshP) {
    var l = liveP.firstChild, f = freshP.firstChild, nf, nl;
    while (f) {
      nf = f.nextSibling;
      if (!l) {
        liveP.appendChild(f);
      } else if (same(l, f)) {
        nl = l.nextSibling;
        if (l.nodeType === 1) syncEl(l, f);
        else if (l.nodeValue !== f.nodeValue) l.nodeValue = f.nodeValue;
        l = nl;
      } else {
        nl = l.nextSibling;
        liveP.replaceChild(f, l);
        l = nl;
      }
      f = nf;
    }
    while (l) { nl = l.nextSibling; liveP.removeChild(l); l = nl; }
  }

  function Runtime(Comp, root, tplText) {
    var tpl = document.createElement('template');
    tpl.innerHTML = tplText;
    this.tpl = tpl.content;
    this.root = root;
    this.queued = false;
    this.comp = new Comp({});
    this.comp.__rt = this;
    var self = this;
    ['click', 'input', 'submit', 'change'].forEach(function (type) {
      root.addEventListener(type, function (e) {
        var want = type === 'change' ? 'input' : type;
        /* بعض المتصفحات القديمة لا تطلق input لقوائم الاختيار */
        if (type === 'change' && e.target.localName !== 'select' && e.target.type !== 'file') return;
        for (var n = e.target; n && n !== root.parentNode; n = n.parentNode) {
          if (n.__h && n.__h[want]) { n.__h[want].call(n, e); return; }
        }
      });
    });
    this.render();
  }
  Runtime.prototype.schedule = function () {
    if (this.queued) return;
    this.queued = true;
    var self = this, go = function () { self.queued = false; self.render(); };
    if (window.requestAnimationFrame) window.requestAnimationFrame(go); else setTimeout(go, 16);
  };
  Runtime.prototype.render = function () {
    var vals = this.comp.renderVals(), frag = document.createDocumentFragment();
    for (var c = this.tpl.firstChild; c; c = c.nextSibling) build(c, vals, frag);
    morph(this.root, frag);
  };

  window.DC = {
    mount: function (Comp) {
      var root = document.getElementById('app'), tplEl = document.getElementById('dc-tpl');
      if (!root || !tplEl) return;
      var rt = new Runtime(Comp, root, tplEl.textContent);
      window.__dcMounted = rt;
      try { window.dispatchEvent(new Event('scroll')); } catch (e) {}
    }
  };
})();
