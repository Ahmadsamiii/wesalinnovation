/* ==========================================================================
 *  وصال: فحص وضوح الوضع الداكن (تباين كل نص وأيقونة مع خلفيته)
 *
 *  على نسخة محلية فقط. من جذر المستودع:
 *      php -S 127.0.0.1:8080 &
 *      NODE_PATH="$(npm root -g)" node tools/check-dark.js
 *
 *  يفتح كل صفحة في الوضع الداكن، بالعربية، على الحاسب والجوال، ويحسب التباين
 *  كما في معيار WCAG 2.2: النص 4.5 على الأقل، والنص الكبير والأيقونات 3. خلفية
 *  العنصر تُجمع من آبائه، والتدرج يُحسب بأضعف ألوانه. ويمرر المؤشر على الروابط
 *  والأزرار ليفحص لونها عند التمرير. ما فوق صورة لا يُحسب ويُعد وحده.
 *  لا يحتاج قاعدة بيانات: لوحة التحكم تُفتح شكلاً بلا بيانات.
 * ========================================================================== */
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8080';
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) {
  console.error('يعمل على خادم محلي فقط (BASE=http://127.0.0.1:PORT).');
  process.exit(2);
}

function audit(hover) {
  const parse = s => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).map(Number); return [p[0], p[1], p[2], p[3] === undefined ? 1 : p[3]]; };
  const over = (a, b) => [0, 1, 2].map(i => a[i] * a[3] + b[i] * (1 - a[3])).concat(1);
  const lum = c => { const f = c.slice(0, 3).map(v => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; };
  const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
  const root = parse(getComputedStyle(document.body).backgroundColor) || [0, 0, 0, 1];
  function bgs(el) {   // كل الخلفيات الممكنة تحت العنصر: لون واحد، أو لون لكل درجة في التدرج
    const layers = [];
    for (let e = el; e; e = e.parentElement) {
      const c = getComputedStyle(e), img = c.backgroundImage;
      if (/url\(/.test(img) && !/svg/.test(img)) return null;
      if (/gradient/.test(img) && c.webkitBackgroundClip !== 'text') {
        const st = (img.match(/rgba?\([^)]+\)/g) || []).map(parse);
        if (st.length) { layers.push(st); if (st.every(x => x[3] === 1)) break; }
      }
      const b = parse(c.backgroundColor);
      if (b && b[3] > 0) { layers.push([b]); if (b[3] === 1) break; }
    }
    let out = [root];
    for (const l of layers.reverse()) out = [].concat(...l.map(x => out.map(o => over(x, o)))).slice(0, 64);
    return out;
  }
  const res = [], seen = new Set(); let n = 0, img = 0;
  const visible = el => el.checkVisibility({ checkOpacity: false, checkVisibilityCSS: true }) && el.getBoundingClientRect().width > 2 && !el.closest('.sr-only,[aria-hidden="true"].sr-only');
  function test(el, kind, label) {
    const c = getComputedStyle(el), bg = bgs(el);
    if (!bg) { img++; return; }
    let col = parse(c.webkitTextFillColor || c.color) || [255, 255, 255, 1];
    if (kind === 'placeholder') col = parse(getComputedStyle(el, '::placeholder').color);
    if (kind === 'text' && c.webkitBackgroundClip === 'text') return;
    if (kind === 'icon') col = parse(c.color);   // الأيقونات كلها currentColor
    let op = 1; for (let e = el; e; e = e.parentElement) if (!e.classList.contains('anim')) op *= +getComputedStyle(e).opacity;
    if (el.closest(':disabled,[aria-disabled="true"]') || op < .05) return;
    const size = parseFloat(c.fontSize), big = size >= 24 || (size >= 18.66 && +c.fontWeight >= 700);
    const need = kind === 'icon' || big ? 3 : 4.5;
    n++;
    const r = Math.min(...bg.map(b => ratio(over([col[0], col[1], col[2], col[3] * op], b), b)));
    if (r < need - .02) {
      const cls = el.closest('[class]'), key = (cls ? '.' + String(cls.getAttribute('class')).split(' ').join('.') : el.tagName) + kind;
      if (!seen.has(key)) { seen.add(key); res.push(`${r.toFixed(1)} < ${need}  ${kind}  ${key.slice(0, 70)}  «${label.trim().slice(0, 32)}»  ${hover || ''}`); }
    }
  }
  const scope = document.body;
  const w = document.createTreeWalker(scope, NodeFilter.SHOW_TEXT);
  while (w.nextNode()) { const t = w.currentNode, e = t.parentElement; if (t.data.trim() && e && !/^(SCRIPT|STYLE|NOSCRIPT|OPTION|TITLE)$/.test(e.tagName) && visible(e)) test(e, 'text', t.data); }
  scope.querySelectorAll('svg').forEach(s => visible(s) && s.querySelector('use') && test(s, 'icon', s.querySelector('use').getAttribute('href') || ''));
  scope.querySelectorAll('input[placeholder],textarea[placeholder]').forEach(i => visible(i) && test(i, 'placeholder', i.placeholder));
  return { res, n, img };
}

(async () => {
  const b = await chromium.launch(); let bad = 0, total = 0;
  const run = async (w, h) => {
    const ctx = await b.newContext({ viewport: { width: w, height: h }, colorScheme: 'dark', reducedMotion: 'reduce' });
    await ctx.addInitScript(() => { try { localStorage.setItem('wesal_contrast', '"dark"'); localStorage.setItem('jd-theme', 'dark'); } catch (e) {} });
    const p = await ctx.newPage(), found = new Set();
    const report = (name, r) => {
      total += r.n; const lines = r.res.filter(x => !found.has(x)); lines.forEach(x => found.add(x)); bad += lines.length;
      console.log(`  ${r.res.length ? '✗' : '✓'} ${w}px ${name}: ${r.n} نص وأيقونة${r.img ? `، و${r.img} فوق صورة` : ''}`); lines.forEach(x => console.log('      ' + x));
    };
    await p.goto(BASE + '/', { waitUntil: 'load' }); await p.waitForTimeout(500);
    await p.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}.anim{opacity:1!important;transform:none!important}' });
    const ids = await p.evaluate(() => [...document.querySelectorAll('.page')].map(x => x.id));
    for (const id of ids) {
      await p.evaluate(id => {
        const k = id.slice(3); document.querySelectorAll('.page').forEach(x => x.classList.toggle('active', x.id === id));
        document.body.classList.toggle('in-dash', k === 'dashboard'); document.getElementById('nav').classList.toggle('scrolled', k !== 'home');
        document.querySelectorAll('.nav-link,.mob-link').forEach(l => l.classList.toggle('on', l.getAttribute('data-pg') === k)); scrollTo(0, 0);
        if (k === 'chat' && !document.querySelector('.chat-msg.user,.msg.user')) { addMsg('user', 'سؤال'); addMsg('ai', 'إجابة فيها **نص** ورابط:\n- نقطة أولى\n- نقطة ثانية'); }
        if (k === 'dashboard') document.querySelectorAll('.dash-panel,.dash-sec,.dp').forEach(x => { x.hidden = false; x.style.display = 'block'; });
      }, id);
      await p.waitForTimeout(80); report(id, await p.evaluate(audit, ''));
      if (id === 'pg-home') { await p.evaluate(() => document.getElementById('nav').classList.add('scrolled')); report(id + ' بعد التمرير', await p.evaluate(audit, '')); }
    }
    for (const f of ['login', 'survey', 'ticket', 'corporate', 'judges']) {
      const r = await p.goto(`${BASE}/${f}.html`, { waitUntil: 'load' }).catch(() => null); if (!r || !r.ok()) continue;
      await p.addStyleTag({ content: '*,*::before,*::after{transition:none!important;animation:none!important}' }).catch(() => {});
      await p.waitForTimeout(300); report(f + '.html', await p.evaluate(audit, ''));
    }
    // لون التمرير بالمؤشر: من قواعد ‎:hover‎ نفسها على أول عنصر ظاهر لكل قاعدة
    if (w > 900) {
      await p.goto(BASE + '/', { waitUntil: 'load' });
      await p.evaluate(() => { const out = []; for (const s of document.styleSheets) { let rs; try { rs = [...s.cssRules]; } catch (e) { continue; } for (const r of rs) if (r.selectorText && r.selectorText.includes(':hover') && r.style.color) out.push(r.cssText.replace(/:hover/g, '')); }
        const st = document.createElement('style'); st.textContent = out.join('\n') + '*,*::before,*::after{transition:none!important;animation:none!important}'; document.head.appendChild(st); });
      for (const id of ids) { await p.evaluate(id => { document.querySelectorAll('.page').forEach(x => x.classList.toggle('active', x.id === id)); document.getElementById('nav').classList.toggle('scrolled', id !== 'pg-home'); }, id); report(id + ' تحت المؤشر', await p.evaluate(audit, '(تحت المؤشر)')); }
    }
    await ctx.close();
  };
  await Promise.all([run(1440, 900), run(390, 844)]);
  await b.close();
  console.log(bad ? `\n✗ ${bad} موضعاً ضعيف الوضوح من ${total}` : `\n✓ كل النصوص والأيقونات واضحة (${total})`);
  process.exit(bad ? 1 : 0);
})();
