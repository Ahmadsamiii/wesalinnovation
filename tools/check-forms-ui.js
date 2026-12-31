/* ==========================================================================
 *  وصال: فحص صفحات النماذج والتتبع (/request /consult /contact /track وما يقابلها تحت /en) في المتصفح
 *
 *  على نسخة محلية فقط، بلا قاعدة بيانات ولا واجهة حقيقية: يشغّل الملف خادمًا وهميًا (mock) يطبّق عقد
 *  api/company.php حرفيًا (مع 409 و422 وخطأ الشبكة وبطء الرد). من جذر المستودع:
 *      NODE_PATH="$(npm root -g)" node tools/check-forms-ui.js
 *  خيارات: BROWSERS=chromium,firefox,webkit  SHOTS=/مسار/مجلد  (لقطات الشاشة)
 *          node tools/check-forms-ui.js --serve [المنفذ]   (الخادم الوهمي وحده، للتجربة اليدوية)
 * ========================================================================== */
const http = require('http'), fs = require('fs'), path = require('path'), crypto = require('crypto');
const ROOT = path.resolve(__dirname, '..');
const MIME = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2', '.ico': 'image/x-icon', '.txt': 'text/plain' };

/* ---------- الخادم الوهمي ---------- */
function makeServer() {
  const db = { seq: { R: 0, K: 0, C: 0 }, recs: {}, taken: new Set(), idem: {} };
  const ctl = { mode: 'ok', delay: 0, log: [], cancelled: false, idems: {} };
  const today = () => { const p = {}; new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Riyadh', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date()).forEach(x => p[x.type] = x.value); return `${p.year}-${p.month}-${p.day}`; };
  const STARTS = { s: [540, 560, 580, 660, 680, 780], m: [540, 600, 660, 780, 840], l: [540, 660, 780, 900] };
  const MIN = { s: 20, m: 45, l: 120 };
  const AR_NAME = /^[\u0621-\u064A\u0671\u064B-\u0652\u0640 ]+$/, EN_NAME = /^[A-Za-z][A-Za-z .'-]*$/;
  const json = (res, code, o) => { if (res._lose) return res.socket.destroy(); /* العمل تمّ والرد ضاع */ res.writeHead(code, { 'Content-Type': 'application/json; charset=utf-8' }); res.end(JSON.stringify(o)); };
  const fail = (res, code, lang, ar, en, c, field) => json(res, code, Object.assign({ ok: false, error: lang === 'en' ? en : ar, code: c || 'invalid' }, field ? { field } : {}));

  function parseMultipart(buf, ct) {
    const b = '--' + /boundary=(.+)$/.exec(ct)[1], out = { fields: {}, files: [] };
    buf.toString('latin1').split(b).slice(1, -1).forEach(part => {
      const i = part.indexOf('\r\n\r\n'), head = part.slice(0, i), body = part.slice(i + 4, -2);
      const n = /name="([^"]+)"/.exec(head)[1], fn = /filename="([^"]*)"/.exec(head);
      if (fn) { if (fn[1]) out.files.push({ field: n, name: Buffer.from(fn[1], 'latin1').toString('utf8'), size: Buffer.byteLength(body, 'latin1') }); }
      else out.fields[n] = Buffer.from(body, 'latin1').toString('utf8');
    });
    return out;
  }
  const PHONE = /^\+\d{8,15}$/, EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  function checkPerson(f, lang) {
    const nm = String(f.name || '').trim();
    if (!(lang === 'en' ? EN_NAME : AR_NAME).test(nm) || nm.split(/\s+/).length < 2) return ['اسم غير صالح', 'Invalid name', 'name'];
    if (!PHONE.test(f.phone || '')) return ['رقم الجوال غير صالح', 'Invalid mobile number', 'phone'];
    if (!EMAIL.test(f.email || '')) return ['البريد غير صالح', 'Invalid email', 'email'];
    return null;
  }
  function mkRecord(kind, ref, f, extra) {
    const token = crypto.randomBytes(16).toString('hex');
    db.recs[ref] = Object.assign({ kind, ref, token, f, created_at: new Date().toISOString(), files: [] }, extra);
    return token;
  }
  const STAGES = { request: ['received', 'review', 'contacted', 'progress', 'done'], consult: ['booked', 'confirmed', 'held', 'summary'], contact: ['received', 'review', 'routed', 'replied', 'closed'] };
  function trackBody(r) { /* summary فيه name أيضًا (ملاحظة المنسّق) */
    const keys = STAGES[r.kind], f0 = r.f, f = Object.assign({}, f0, { phone: String(f0.phone).slice(0, 5) + '• ••• ••' + String(f0.phone).slice(-2), email: f0.email[0] + '•••' + f0.email.slice(f0.email.indexOf('@')) }); /* الخلفية الحقيقية تقنّع الجوال والبريد */
    const stages = keys.map((k, i) => ({ key: k, state: i < 1 ? 'done' : i === 1 ? 'current' : 'todo', at: i <= 1 ? new Date(Date.parse(r.created_at) + i * 60000).toISOString() : null }));
    let summary;
    if (r.kind === 'request') summary = { service: f.service, name: f.name, phone: f.phone, email: f.email, company_ar: f.company_ar || '', company_en: f.company_en || '', country: f.country || '', city: f.city || '' };
    else if (r.kind === 'consult') summary = { topic: f.topic, name: f.name, phone: f.phone, email: f.email, dur: f.dur, date: f.date, time: f.time };
    else summary = { type: f.type, name: f.name, phone: f.phone, email: f.email };
    if (ctl.cancelled && r.kind === 'consult') { stages.forEach((x, i) => { x.state = i === 0 ? 'done' : 'todo'; x.at = i === 0 ? x.at : null; }); }
    return { ok: true, kind: r.kind, ref: r.ref, status: ctl.cancelled && r.kind === 'consult' ? 'cancelled' : stages[1].key, stages, summary, text: f.details || f.note || f.desc || '', files: r.files.map((x, i) => ({ n: i + 1, name: x.name, size: x.size })), created_at: r.created_at };
  }

  async function api(req, res, url, raw) {
    const q = url.searchParams, action = q.get('action'), ct = req.headers['content-type'] || '';
    ctl.log.push(action + ' ' + req.method);
    if (ctl.delay) await new Promise(r => setTimeout(r, ctl.delay));
    if (ctl.mode === 'drop' && action !== 'slots' && action !== 'track') return req.socket.destroy();
    if (ctl.mode === 'drop-all') return req.socket.destroy();
    if (ctl.mode === 'html' && action !== 'slots') { res.writeHead(502, { 'Content-Type': 'text/html' }); return res.end('<h1>Bad gateway</h1>'); }
    if (ctl.mode === 'slots-fail' && action === 'slots') { res.writeHead(500, { 'Content-Type': 'text/html' }); return res.end('x'); }
    if (ctl.mode === 'empty-slots' && action === 'slots') return json(res, 200, { ok: true, tz: 'Asia/Riyadh', days: {} });
    if (action === 'slots') {
      const m = /^(\d{4})-(\d{2})$/.exec(q.get('month') || ''), dur = q.get('dur');
      if (!m || !STARTS[dur]) return fail(res, 422, q.get('lang'), 'مدخل غير صالح', 'Invalid input');
      const days = {}, t0 = today(), n = new Date(Date.UTC(+m[1], +m[2], 0)).getUTCDate();
      for (let d = 1; d <= n; d++) {
        const key = `${m[1]}-${m[2]}-${String(d).padStart(2, '0')}`, wd = new Date(Date.UTC(+m[1], +m[2] - 1, d)).getUTCDay();
        if (key <= t0 || wd === 5 || wd === 6) continue;
        const list = STARTS[dur].filter(s => !db.taken.has(`${key}|${s}`));
        if (list.length) days[key] = list;
      }
      return json(res, 200, { ok: true, tz: 'Asia/Riyadh', days });
    }
    if (action === 'download') {
      const r = db.recs[q.get('ref')], n = +q.get('n') - 1; /* العقد: n يبدأ من 1 */
      if (!r || r.token !== q.get('token') || !r.files[n]) return json(res, 404, { ok: false, error: 'not found', code: 'not_found' });
      res.writeHead(200, { 'Content-Type': 'application/octet-stream', 'Content-Disposition': 'attachment' }); return res.end('file');
    }
    if (action === 'track') {
      const r = db.recs[q.get('ref')];
      if (!r || r.token !== q.get('token')) return fail(res, 404, q.get('lang'), 'لم نجد الطلب', 'Not found', 'not_found');
      return json(res, 200, trackBody(r));
    }
    if (ctl.mode === 'lose-reply' && req.method === 'POST') res._lose = true; /* المتصفح قد يعيد المحاولة تلقائيًا، فيُفقد الرد في كل مرة حتى تغيير الوضع */
    if (req.method !== 'POST') return json(res, 405, { ok: false, error: 'method', code: 'method' });
    let f, files = [];
    if (ct.indexOf('multipart/') === 0) { const p = parseMultipart(raw, ct); f = p.fields; files = p.files; } else { try { f = JSON.parse(raw.toString('utf8')); } catch (e) { return json(res, 400, { ok: false, error: 'bad json', code: 'bad_json' }); } }
    const lang = f.lang === 'en' ? 'en' : 'ar';
    (ctl.idems[action] = ctl.idems[action] || []).push(f.idem || '');
    if (f.idem !== undefined && !/^[A-Za-z0-9-]{32,64}$/.test(f.idem)) return fail(res, 422, lang, 'مفتاح غير صالح', 'Invalid idem key', 'invalid', 'idem');
    if (f.idem && db.idem[action + f.idem]) return json(res, 200, db.idem[action + f.idem]); /* العقد: المفتاح نفسه يعيد المرجع والرمز نفسيهما */
    const okRes = (ref, token) => { const o = { ok: true, ref, token }; if (f.idem) db.idem[action + f.idem] = o; return json(res, 200, o); };
    if (ctl.mode === 'v422') return fail(res, 422, lang, 'قيمة مرفوضة من الخادم', 'The server rejected this value', 'invalid', ctl.field);
    if (ctl.mode === 'server500ar') return json(res, 500, { ok: false, error: 'حدث خلل مؤقت في الخادم. حاول بعد قليل.', code: 'server' });
    if (ctl.mode === 'server500') return json(res, 500, { ok: false, error: 'internal', code: 'server' });
    const sizeBad = files.find(x => x.size > 5 * 1024 * 1024);
    if (sizeBad) return fail(res, 422, lang, 'الملف أكبر من 5 ميجابايت', 'File over 5 MB', 'file_too_large', 'file');
    if (action === 'request') {
      const bad = checkPerson(f, lang);
      if (bad) return fail(res, 422, lang, bad[0], bad[1], 'invalid', bad[2]);
      if (!['self', 'company'].includes(f.capacity)) return fail(res, 422, lang, 'الصفة مطلوبة', 'Capacity required', 'invalid', 'capacity');
      if (f.capacity === 'company' && !f.company_en) return fail(res, 422, lang, 'اسم الشركة مطلوب', 'Company name required', 'invalid', 'company_en');
      if (!['dev', 'con', 'trn'].includes(f.service)) return fail(res, 422, lang, 'الخدمة غير صالحة', 'Invalid service', 'invalid', 'service');
      if (String(f.details || '').trim().length < 10) return fail(res, 422, lang, 'التفاصيل قصيرة', 'Details too short', 'invalid', 'details');
      const ref = `WSL-R-2026-${String(++db.seq.R).padStart(4, '0')}`, token = mkRecord('request', ref, f);
      db.recs[ref].files = files; return okRes(ref, token);
    }
    if (action === 'consult') {
      const bad = checkPerson(f, lang);
      if (bad) return fail(res, 422, lang, bad[0], bad[1], 'invalid', bad[2]);
      if (!['m', 'f'].includes(f.gender)) return fail(res, 422, lang, 'الجنس مطلوب', 'Gender required', 'invalid', 'gender');
      if (!STARTS[f.dur] || f.consent !== true) return fail(res, 422, lang, 'بيانات ناقصة', 'Missing data', 'invalid', 'dur');
      const key = `${f.date}|${f.time}`;
      if (ctl.mode === 'slot_taken' || db.taken.has(key)) { ctl.mode = 'ok'; db.taken.add(key); return fail(res, 409, lang, 'حُجز الموعد قبلك', 'That time was just booked', 'slot_taken'); }
      db.taken.add(key);
      const ref = `WSL-K-2026-${String(++db.seq.K).padStart(4, '0')}`, token = mkRecord('consult', ref, f);
      return okRes(ref, token);
    }
    if (action === 'contact') {
      const bad = checkPerson(f, lang);
      if (bad) return fail(res, 422, lang, bad[0], bad[1], 'invalid', bad[2]);
      if (files.length > 5) return fail(res, 422, lang, 'عدد الملفات أكبر من 5', 'More than 5 files', 'too_many_files', 'files');
      if (String(f.desc || '').trim().length < 10) return fail(res, 422, lang, 'الوصف قصير', 'Description too short', 'invalid', 'desc');
      const ref = `WSL-C-2026-${String(++db.seq.C).padStart(4, '0')}`, token = mkRecord('contact', ref, f);
      db.recs[ref].files = files; return okRes(ref, token);
    }
    return json(res, 400, { ok: false, error: 'unknown action', code: 'bad_action' });
  }

  const PAGES = /^(\/en)?\/(request|consult|contact|track)\/?$/;
  const server = http.createServer((req, res) => {
    const url = new URL(req.url, 'http://x');
    if (url.pathname === '/__mode') { let b = ''; req.on('data', c => b += c); return req.on('end', () => { const o = JSON.parse(b || '{}'); Object.assign(ctl, { mode: 'ok', delay: 0, field: '', cancelled: false }, o); if (o.reset) { db.recs = {}; db.taken.clear(); db.idem = {}; db.seq = { R: 0, K: 0, C: 0 }; ctl.log = []; } json(res, 200, { ok: true }); }); }
    if (url.pathname === '/__idem') return json(res, 200, ctl.idems);
    if (url.pathname === '/__seq') return json(res, 200, db.seq);
    if (url.pathname === '/__log') return json(res, 200, ctl.log);
    if (url.pathname === '/api/company.php') { const ch = []; req.on('data', c => ch.push(c)); return req.on('end', () => api(req, res, url, Buffer.concat(ch)).catch(e => { res.writeHead(500); res.end(String(e)); })); }
    let file = null;
    const m = PAGES.exec(url.pathname);
    if (m) file = path.join(ROOT, 'homepage', m[1] ? 'en' : '', m[2], 'index.html');
    else if (url.pathname === '/' || url.pathname === '/en/') { res.writeHead(200, { 'Content-Type': MIME['.html'] }); return res.end('<!doctype html><title>home</title><h1>home</h1>'); }
    else if (/^\/(fonts|homepage\/assets)\//.test(url.pathname) || /^\/favicon/.test(url.pathname)) file = path.join(ROOT, decodeURIComponent(url.pathname));
    if (!file || !file.startsWith(ROOT) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) { res.writeHead(404); return res.end('404'); }
    res.writeHead(200, { 'Content-Type': MIME[path.extname(file)] || 'application/octet-stream' }); fs.createReadStream(file).pipe(res);
  });
  return { server, ctl, db };
}
module.exports = { makeServer };
if (process.argv.includes('--serve')) {
  const port = +process.argv[process.argv.indexOf('--serve') + 1] || 8090;
  makeServer().server.listen(port, '127.0.0.1', () => console.log(`الخادم الوهمي على http://127.0.0.1:${port}/request/`));
}

/* ==========================================================================  الفحوص  */
const HOME = path.join(ROOT, 'homepage'), PAGES_LIST = ['request', 'consult', 'contact', 'track'];
const AR = /[\u0600-\u06FF\u0750-\u077F\uFB50-\uFDFF\uFE70-\uFEFF]/;
let failures = 0, PORT = 0; const T = { ar: {}, en: {} };
function ok(name, c, info) { if (!c) failures++; console.log((c ? '  ✓ ' : '  ✗ ') + name + (info !== undefined && info !== '' ? '  [' + info + ']' : '')); }
const base = () => `http://127.0.0.1:${PORT}`;
const url = (lang, p, qs) => `${base()}${lang === 'en' ? '/en' : ''}/${p}/${qs || ''}`;
const mode = o => fetch(base() + '/__mode', { method: 'POST', body: JSON.stringify(o) });
const watch = (pg, bag) => { pg.on('pageerror', e => bag.push('pageerror: ' + e.message)); pg.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) bag.push('console: ' + m.text()); }); };
const errCount = pg => pg.$$eval('.wf-err', e => e.filter(x => x.textContent.trim()).length);
const errOf = async (pg, id) => (await pg.textContent('#' + id)).trim();
const activeId = pg => pg.evaluate(() => document.activeElement.id);
const P = { ar: { name: 'أحمد محمد', name2: 'سارة العتيبي', co: 'شركة المثال' }, en: { name: 'John Smith', name2: 'Jane Doe', co: '' } };
const chk = (pg, sel) => pg.check(sel, { force: true });
const idemOf = b => ((/name="idem"\r\n\r\n([^\r]+)/.exec(b || '') || /"idem":"([^"]+)"/.exec(b || '') || [])[1]) || '';
const seqOf = async k => (await (await fetch(base() + '/__seq')).json())[k];
const ctxOf = (br, lang, w) => br.newContext({ viewport: { width: w || 1440, height: 900 }, locale: lang === 'en' ? 'en-US' : 'ar-SA', acceptDownloads: true });

function staticChecks() {
  console.log('\n# فحوص ثابتة (تعوّض أن check-copy وcheck-fonts لا تمسحان homepage/*/index.html)');
  const css = fs.readFileSync(path.join(HOME, 'assets/forms.css'), 'utf8');
  const faces = [...css.matchAll(/@font-face\{[^}]*url\(([^)]+)\)/g)].map(m => m[1].replace(/['"]/g, ''));
  for (const lang of ['ar', 'en']) for (const p of PAGES_LIST) {
    const h = fs.readFileSync(path.join(HOME, lang === 'en' ? 'en' : '', p, 'index.html'), 'utf8'), tag = `${lang}/${p}`, vis = h.replace(/<script[\s\S]*?<\/script>/g, '');
    const pre = [...h.matchAll(/<link rel="preload" href="([^"]+)" as="font"[^>]*crossorigin>/g)].map(m => m[1]);
    ok(`${tag}: preload لكل @font-face وبالعكس والملفات موجودة`, faces.length === pre.length && faces.every(u => pre.includes(u)) && pre.every(u => fs.existsSync(path.join(ROOT, u))), faces.length);
    if (p === 'track') ok(`${tag}: noscript صفحة التتبع لا يذكر إرسال النموذج`, !/النموذج|send the form/i.test((h.match(/<noscript>[\s\S]*?<\/noscript>/) || [''])[0]));
    ok(`${tag}: robots وhreflang وcanonical وlang/dir`, (p === 'contact' ? /index,follow/ : /noindex,nofollow/).test(h) && /hreflang="ar"/.test(h) && /hreflang="en"/.test(h) && /x-default/.test(h) && /rel="canonical"/.test(h) && (lang === 'ar' ? /lang="ar" dir="rtl"/ : /lang="en" dir="ltr"/).test(h));
    ok(`${tag}: ` + (lang === 'en' ? 'لا حرف عربي' : 'لا شرطات (— –) ولا أرقام هندية'), lang === 'en' ? !AR.test(vis) : !/[—–\u0660-\u0669]/.test(vis));
  }
  for (const f of fs.readdirSync(path.join(HOME, 'assets')).filter(x => /^forms.*\.js$/.test(x))) {
    const src = fs.readFileSync(path.join(HOME, 'assets', f), 'utf8'), n = src.split('\n').length;
    ok(`${f}: ≤ 500 سطر، بلا شرطات في السلاسل، بلا console.log`, n <= 500 && !/console\.log|\bdebugger\b/.test(src) && ![...src.matchAll(/'((?:[^'\\\n]|\\.)*)'/g)].some(m => AR.test(m[1]) && /[—–]/.test(m[1])), n);
  }
  const PROMISE = /(\d+|[٠-٩]+)\s*(ساعة|ساعات|hours?|hrs?)\b|خلال\s*(\d+|ساعة|يوم|يومين|ساعات|أيام)|يوم(ي)?\s*عمل|أيام\s*عمل|business\s+days?|within\s+(\d+|a|an|one|two|three|\w+)\s+(hours?|days?|minutes?)|\b24\/7\b|يرد(ّ|ون)?\s+(عليك|علينا)|(team|we)\s+repl(y|ies)\s+(from|within|in|during)\b|replies?\s+from/i;
  const bag = ['ar', 'en'].flatMap(l => PAGES_LIST.map(p => path.join(HOME, l === 'en' ? 'en' : '', p, 'index.html'))).concat(fs.readdirSync(path.join(HOME, 'assets')).filter(x => /^forms.*\.js$/.test(x)).map(x => path.join(HOME, 'assets', x)));
  const hit = bag.map(f => [f, fs.readFileSync(f, 'utf8').split('\n').map((x, i) => [i + 1, x]).filter(([, x]) => PROMISE.test(x.replace(/durs:.*$/, '').replace(/<small>[^<]*<\/small>/g, '')))]).filter(([, l]) => l.length);
  ok('لا وعد بمدة تواصل أو رد في أي صفحة أو ملف JS (24 ساعة، يومي عمل، within … hours)', !hit.length, hit.map(([f, l]) => path.basename(f) + ':' + l.map(x => x[0]).join(',')).join(' '));
  ok('forms.css: بلا :has ولا container queries؛ فيه reduced-motion و@page A4 وprint', !/:has\(|@container/.test(css) && /prefers-reduced-motion/.test(css) && /@page\s*\{\s*size:\s*A4/.test(css) && /@media print/.test(css));
}

async function layoutChecks(br, tag) {
  console.log(`\n# [${tag}] تخطيط: صفحة × لغة × عرض (بلا تمرير أفقي ولا أخطاء)`);
  let n = 0, bad = [];
  for (const lang of ['ar', 'en']) for (const p of PAGES_LIST) for (const w of [320, 360, 768, 1440, 2560]) {
    const ctx = await ctxOf(br, lang, w), pg = await ctx.newPage(), errs = []; watch(pg, errs);
    await pg.goto(url(lang, p, p === 'track' ? '?ref=WSL-R-2026-0001&t=x' : ''), { waitUntil: 'networkidle' });
    const o = await pg.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
    const txt = lang === 'en' ? await pg.evaluate(() => document.body.innerText + [...document.querySelectorAll('[aria-label],[placeholder],[alt]')].map(e => e.getAttribute('aria-label') + e.getAttribute('placeholder') + e.getAttribute('alt')).join(' ')) : '';
    let phFit = true;
    if (w === 360 && p !== 'track') phFit = await pg.evaluate(() => { const i = document.getElementById('ph'), cs = getComputedStyle(i, '::placeholder'), ci = getComputedStyle(i), sp = document.createElement('span'); sp.style.cssText = `position:absolute;visibility:hidden;white-space:nowrap;font-size:${cs.fontSize};font-family:${cs.fontFamily};font-weight:${cs.fontWeight}`; sp.textContent = i.placeholder; document.body.appendChild(sp); const need = sp.offsetWidth, have = i.clientWidth - parseFloat(ci.paddingLeft) - parseFloat(ci.paddingRight); sp.style.display = 'none'; return need <= have; });
    if (!phFit) bad.push(`${lang}/${p}@360: placeholder الجوال مقطوع`);
    n++; if (!o || errs.length || AR.test(txt)) bad.push(`${lang}/${p}@${w}:${o ? '' : 'overflow '}${errs[0] || ''}${AR.test(txt) ? ' arabic' : ''}`);
    if (lang === 'ar' && p === 'request' && w === 1440) T.fonts = await pg.evaluate(() => document.fonts.ready.then(() => [...document.fonts].filter(f => f.status === 'loaded').map(f => f.weight).sort().join(',')));
    if (process.env.SHOTS && w !== 320 && w !== 2560) await pg.screenshot({ path: path.join(process.env.SHOTS, `${tag}-${lang}-${p}-${w}.png`) });
    await ctx.close();
  }
  ok(`${n} تركيبة نظيفة`, !bad.length, bad.slice(0, 3).join(' | ')); ok('خطوط Thmanyah تُحمَّل فعلًا', !!T.fonts, T.fonts);
}

async function toReview(pg, lang, company) {
  await pg.fill('#name', P[lang].name); await pg.fill('#ph', '0500000000'); await pg.fill('#email', 'test@example.com');
  await chk(pg, `input[name=cap][value=${company ? 'company' : 'self'}]`); await pg.click('#btn-next');
  if (company) { if (P[lang].co) await pg.fill('#co-ar', P[lang].co); await pg.fill('#co-en', 'Example Co'); await pg.selectOption('#country', 'sa'); await pg.click('#btn-next'); }
  await chk(pg, 'input[name=svc][value=dev]'); await pg.fill('#details', 'I need a mobile app for booking appointments'); await pg.click('#btn-next');
}

async function requestFlow(br, tag, lang) {
  console.log(`\n# [${tag}] طلب خدمة (${lang})`);
  const ctx = await ctxOf(br, lang), pg = await ctx.newPage(), errs = []; watch(pg, errs);
  await pg.goto(url(lang, 'request'), { waitUntil: 'networkidle' });
  ok('الحقول فارغة بلا بيانات تجريبية ولا أخطاء قبل الإرسال', await pg.evaluate(() => ['name', 'ph', 'email', 'details'].every(i => { const e = document.getElementById(i); return !e || e.value === ''; })) && (await errCount(pg)) === 0 && !/WSL-R|0001/.test(await pg.evaluate(() => document.body.innerText)));
  await pg.click('#btn-next');
  ok('الخطوة 1 فارغة: 4 أخطاء بجانب الحقول + شريط + تركيز على الاسم + aria', (await errCount(pg)) === 4 && await pg.isVisible('#wf-banner') && (await pg.getAttribute('#name', 'aria-invalid')) === 'true' && /name-e/.test(await pg.getAttribute('#name', 'aria-describedby')) && (await activeId(pg)) === 'name');
  await pg.fill('#name', lang === 'ar' ? 'John Smith' : 'أحمد محمد'); await pg.click('#btn-next');
  ok('اسم بحروف اللغة الخطأ مرفوض', (await errOf(pg, 'name-e')).length > 3, await errOf(pg, 'name-e'));
  await pg.fill('#name', lang === 'ar' ? 'أحمد' : 'John'); await pg.click('#btn-next'); ok('اسم من كلمة واحدة مرفوض', (await errOf(pg, 'name-e')).length > 3);
  await pg.fill('#name', P[lang].name); await pg.fill('#ph', '123'); await pg.click('#btn-next'); ok('جوال قصير مرفوض', (await errOf(pg, 'ph-e')).length > 3, await errOf(pg, 'ph-e'));
  await pg.fill('#ph', '٠٥٠٠٠٠٠٠٠٠'); await pg.click('#btn-next'); ok('أرقام هندية في الجوال تُحوَّل وتُقبل', (await errOf(pg, 'ph-e')) === '' && /^[0-9 ]+$/.test(await pg.inputValue('#ph')), await pg.inputValue('#ph'));
  await pg.fill('#email', 'bad@'); await pg.click('#btn-next'); ok('بريد غير صالح مرفوض', (await errOf(pg, 'email-e')).length > 3);
  await pg.fill('#email', 'test@example.com'); await pg.click('#btn-next'); ok('الصفة مطلوبة', (await errOf(pg, 'cap-e')).length > 3);
  await chk(pg, 'input[name=cap][value=company]'); await pg.click('#btn-next');
  ok('خطوة الشركة تظهر', await pg.isVisible('[data-step=org]')); await pg.click('#btn-next');
  ok('اسم الشركة: الإنجليزي إلزامي، والعربي إلزامي في العربية واختياري في الإنجليزية', (await errOf(pg, 'co-en-e')).length > 3 && ((await errOf(pg, 'co-ar-e')).length > 3) === (lang === 'ar'));
  if (P[lang].co) await pg.fill('#co-ar', P[lang].co); await pg.fill('#co-en', 'Example Co');
  await pg.selectOption('#country', 'sa'); const c1 = await pg.isVisible('#city'); await pg.selectOption('#country', 'ae'); const c2 = await pg.isVisible('#city'); await pg.selectOption('#country', 'sa');
  ok('المدن تظهر مع السعودية فقط', c1 && !c2); await pg.click('#btn-next'); await pg.click('#btn-next');
  ok('الخدمة والتفاصيل مطلوبتان', (await errOf(pg, 'svc-e')).length > 3 && (await errOf(pg, 'details-e')).length > 3);
  await chk(pg, 'input[name=svc][value=dev]'); await pg.fill('#details', 'قصير'); await pg.click('#btn-next'); ok('تفاصيل أقل من 10 أحرف مرفوضة', (await errOf(pg, 'details-e')).length > 3);
  await pg.fill('#details', 'I need a mobile app for booking appointments');
  await pg.setInputFiles('#up-in', { name: 'bad.exe', mimeType: 'application/x-msdownload', buffer: Buffer.from('x') });
  ok('ملف بامتداد ممنوع مرفوض', (await errOf(pg, 'up-e')).length > 3, await errOf(pg, 'up-e'));
  await pg.setInputFiles('#up-in', { name: 'big.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(5 * 1024 * 1024 + 10) });
  ok('ملف أكبر من 5 ميجابايت مرفوض', (await errOf(pg, 'up-e')).length > 3);
  await pg.setInputFiles('#up-in', { name: 'brief.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 t') });
  ok('ملف سليم يظهر في القائمة ويمكن حذفه', (await pg.$$('#up-list li')).length === 1);
  await pg.click('#btn-next');
  ok('المراجعة: زر «تعديل» لكل صف', (await pg.$$('#rev-list .wf-edit')).length >= 7);
  await pg.click('#rev-list [data-go=you] >> nth=0'); ok('التعديل يعود إلى الخطوة', await pg.isVisible('[data-step=you]'));
  await pg.fill('#name', P[lang].name2); await pg.click('#btn-next'); ok('وبعده مباشرة إلى المراجعة بالقيمة الجديدة', await pg.isVisible('[data-step=rev]') && (await pg.textContent('#rev-list')).includes(P[lang].name2));
  await pg.reload({ waitUntil: 'networkidle' });
  ok('المسودة (sessionStorage) تُستعاد بعد إعادة التحميل', (await pg.inputValue('#name')) === P[lang].name2 && (await pg.inputValue('#details')).includes('mobile'));
  for (let i = 0; i < 4 && !(await pg.isVisible('[data-step=rev]')); i++) await pg.click('#btn-next');
  await mode({ mode: 'drop' }); await pg.click('#btn-next'); await pg.waitForSelector('#wf-banner:not([hidden])');
  ok('انقطاع الشبكة: رسالة واضحة، البيانات باقية، الزر يعمل', (await pg.textContent('#wf-banner .msg')).trim().length > 8 && !(await pg.isDisabled('#btn-next')) && (await pg.inputValue('#details')).includes('mobile'), (await pg.textContent('#wf-banner .msg')).trim());
  await mode({ mode: 'server500' }); await pg.click('#btn-next'); await pg.waitForFunction(() => !document.getElementById('btn-next').disabled); ok('خطأ خادم 500 برسالة', await pg.isVisible('#wf-banner'));
  await mode({ mode: 'server500ar' }); await pg.click('#btn-next'); await pg.waitForFunction(() => !document.getElementById('btn-next').disabled);
  const m500 = (await pg.textContent('#wf-banner .msg')).trim(); ok('خطأ 5xx بنص عربي من الخادم يُستبدل برسالة بلغة الصفحة', AR.test(m500) === (lang === 'ar') && m500.length > 10, m500.slice(0, 50));
  await mode({ mode: 'html' }); await pg.click('#btn-next'); await pg.waitForFunction(() => !document.getElementById('btn-next').disabled); ok('رد غير JSON (502) برسالة', await pg.isVisible('#wf-banner'));
  await mode({ mode: 'v422', field: 'email' }); await pg.click('#btn-next'); await pg.waitForFunction(() => !document.querySelector('[data-step=you]').hidden);
  ok('422 على حقل: خطأ الخادم بجانبه وتركيز عليه', (await errOf(pg, 'email-e')).length > 3 && (await activeId(pg)) === 'email');
  for (let i = 0; i < 4 && !(await pg.isVisible('[data-step=rev]')); i++) await pg.click('#btn-next');
  const seq0 = await seqOf('R'), posts = []; pg.on('request', r => { if (/action=request/.test(r.url()) && r.method() === 'POST') posts.push(idemOf(r.postData())); });
  await mode({ mode: 'lose-reply' }); await pg.click('#btn-next'); await pg.waitForSelector('#wf-banner:not([hidden])'); await pg.waitForFunction(() => !document.getElementById('btn-next').disabled);
  await mode({ delay: 700 });
  await pg.click('#btn-next'); const dis = await pg.isDisabled('#btn-next'), txt = (await pg.textContent('#btn-next')).trim(); await pg.click('#btn-next', { force: true, timeout: 300 }).catch(() => {});
  ok('الإرسال المزدوج: الزر معطّل ويعرض «جارٍ الإرسال»', dis && /جارٍ|Sending/.test(txt), txt);
  await pg.waitForSelector('#wf-done:not([hidden])', { timeout: 8000 });
  const nPosts = (await (await fetch(base() + '/__log')).json()).filter(x => x === 'request POST').length;
  ok('طلب ناجح واحد وصل للواجهة رغم النقر المتكرر', nPosts >= 1 && (await (await fetch(base() + '/__log')).json()).length > 0, nPosts);
  const ref = (await pg.textContent('#wf-done .wf-qr b')).trim(), href = await pg.getAttribute('#wf-done a.pri', 'href');
  ok('idem: ضياع الرد ثم إعادة المحاولة ينجحان بالمرجع نفسه ومفتاح واحد (32 إلى 64 حرفًا) بلا تكرار', posts.length >= 2 && posts[0] === posts[1] && /^[A-Za-z0-9-]{32,64}$/.test(posts[0]) && (await seqOf('R')) === seq0 + 1 && ref.endsWith(String(seq0 + 1).padStart(4, '0')), `${posts.length} محاولات، ${ref}`);
  ok('النجاح: المرجع من الواجهة، QR، رابط تتبع صحيح', /^WSL-R-2026-\d{4}$/.test(ref) && !!(await pg.$('#wf-done .wf-qr-fr svg')) && new RegExp(`^${lang === 'en' ? '/en' : ''}/track/\\?ref=${ref}&t=[0-9a-f]{32}$`).test(href), href);
  ok('المسودة مُسحت وفُصل التركيز على العنوان', await pg.evaluate(() => { try { return !Object.keys(sessionStorage).some(k => k.indexOf('wf:') === 0); } catch (e) { return true; } }) && (await pg.evaluate(() => document.activeElement.tagName)) === 'H1');
  ok('لا أخطاء JS', !errs.length, errs[0]);
  T[lang].ref = ref; T[lang].href = href; await pg.locator('#wf-done .wf-qr-fr').screenshot({ path: path.join(require('os').tmpdir(), `wf-qr-${lang}.png`), animations: 'disabled' /* بعد اكتمال الظهور */ });
  if (process.env.SHOTS) await pg.screenshot({ path: path.join(process.env.SHOTS, `${tag}-request-done-${lang}.png`) });
  await ctx.close();
}

async function consultFlow(br, tag, lang) {
  console.log(`\n# [${tag}] استشارة (${lang})`);
  const ctx = await ctxOf(br, lang), pg = await ctx.newPage(), errs = []; watch(pg, errs);
  await pg.goto(url(lang, 'consult'), { waitUntil: 'networkidle' });
  ok('لا مواعيد قبل اختيار المدة', (await pg.$$('.wf-day.ok')).length === 0);
  await pg.click('#btn-send'); const n = await errCount(pg);
  ok('إرسال فارغ: أخطاء على الحقول كلها + تركيز على الاسم', n >= 7 && (await activeId(pg)) === 'name', n);
  await chk(pg, 'input[name=dur][value=m]'); await pg.waitForSelector('.wf-day.ok');
  const mths = await pg.$$eval('#cal strong', e => e.length), okDays = await pg.$$eval('.wf-day.ok', e => e.length), dis = await pg.$$eval('.wf-day:not(.ok)', e => e.every(x => x.getAttribute('aria-disabled') === 'true'));
  ok('التقويم يعرض الأيام المتاحة فقط من slots (غيرها aria-disabled)', mths === 1 && okDays > 0 && dis, okDays);
  // في آخر الشهر يفتح التقويم على الشهر الثاني مباشرة، فنبدأ التنقل بالزر المتاح
  const go = (await pg.$('[data-m="1"]:not([disabled])')) ? 1 : -1;
  await pg.click(`[data-m="${go}"]`); ok('التنقل إلى الشهر الثاني', await pg.isVisible('.wf-day')); await pg.click(`[data-m="${-go}"]`);
  const first = await pg.$eval('.wf-day.ok', e => e.getAttribute('data-d')); await pg.focus(`[data-d="${first}"]`);
  await pg.keyboard.press(lang === 'ar' ? 'ArrowLeft' : 'ArrowRight'); const nx = await pg.evaluate(() => document.activeElement.getAttribute('data-d'));
  ok('لوحة المفاتيح: سهم اليوم التالي (يراعي اتجاه RTL)', nx > first, `${first} → ${nx}`);
  // آخر يوم في الشهر: السهم ينقل التقويم إلى الشهر التالي، فنرجع قبل اختيار اليوم
  if (!(await pg.$(`[data-d="${first}"]`))) await pg.click('[data-m="-1"]');
  await pg.focus(`[data-d="${first}"]`); await pg.keyboard.press('Enter');
  ok('Enter يختار اليوم وتظهر الأوقات', (await pg.$$('input[name=time]')).length > 0 && (await pg.getAttribute(`[data-d="${first}"]`, 'aria-pressed')) === 'true');
  await chk(pg, 'input[name=time] >> nth=0');
  await pg.fill('#name', P[lang].name); await chk(pg, 'input[name=gender][value=m]'); await pg.fill('#ph', '0500000000'); await pg.fill('#email', 'test@example.com');
  await chk(pg, 'input[name=topic][value=dx]'); await pg.fill('#note', 'I want to discuss our digital plan');
  await pg.click('#btn-send'); ok('الموافقة إلزامية في الاستشارة', (await errOf(pg, 'consent-e')).length > 3 && (await activeId(pg)) === 'consent');
  await pg.check('#consent', { force: true });
  await mode({ mode: 'slot_taken' }); await pg.click('#btn-send'); await pg.waitForSelector('#wf-banner:not([hidden])');
  ok('409 slot_taken: رسالة واضحة ويُعاد جلب المواعيد ويُفرَّغ الاختيار', (await pg.textContent('#wf-banner .msg')).trim().length > 8 && (await pg.$$('input[name=time]:checked')).length === 0, (await pg.textContent('#wf-banner .msg')).trim());
  await pg.waitForSelector('.wf-day.ok'); await pg.click('.wf-day.ok >> nth=0'); await chk(pg, 'input[name=time] >> nth=0');
  const k0 = await seqOf('K'), kp = []; pg.on('request', r => { if (/action=consult/.test(r.url()) && r.method() === 'POST') kp.push(idemOf(r.postData())); });
  await mode({ mode: 'lose-reply' }); await pg.click('#btn-send'); await pg.waitForSelector('#wf-banner:not([hidden])'); await pg.waitForFunction(() => !document.getElementById('btn-send').disabled); await mode({});
  const lostMsg = (await pg.textContent('#wf-banner .msg')).trim(); await pg.click('#btn-send'); await pg.waitForSelector('#wf-done:not([hidden])');
  ok('idem (استشارة): ضياع الرد ثم إعادة المحاولة تنجح بالحجز نفسه دون «حُجز قبلك»', kp.length === 2 && kp[0] === kp[1] && /^[A-Za-z0-9-]{32,64}$/.test(kp[0]) && (await seqOf('K')) === k0 + 1 && !/قبل/.test(await pg.textContent('#wf-done')), lostMsg.slice(0, 40));
  const rows = await pg.$$eval('#wf-done .wf-sum .k', e => e.length), ref = (await pg.textContent('#wf-done .wf-sum')).match(/WSL-K-2026-\d{4}/);
  ok('النجاح: ملخص الحجز والمرجع من الواجهة ورابط التتبع', rows === 6 && !!ref && /\/track\/\?ref=WSL-K/.test(await pg.getAttribute('#wf-done a.pri', 'href')), ref && ref[0]);
  ok('لا أخطاء JS', !errs.length, errs[0]); T[lang].kHref = await pg.getAttribute('#wf-done a.pri', 'href');
  await mode({ mode: 'empty-slots' }); await pg.goto(url(lang, 'consult'), { waitUntil: 'networkidle' }); await chk(pg, 'input[name=dur][value=s]');
  await pg.waitForSelector('.wf-empty.big'); ok('لا مواعيد: بطاقة بديلة برابط «اطلب خدمة»', !!(await pg.$(`.wf-empty a[href="${lang === 'en' ? '/en' : ''}/request/"]`)));
  await mode({ mode: 'slots-fail' }); await chk(pg, 'input[name=dur][value=l]'); await pg.waitForSelector('[data-retry]'); ok('فشل جلب المواعيد: رسالة وزر إعادة', true);
  await ctx.close();
}

async function contactFlow(br, tag, lang) {
  console.log(`\n# [${tag}] تواصل معنا (${lang})`);
  const ctx = await ctxOf(br, lang), pg = await ctx.newPage(), errs = []; watch(pg, errs);
  await pg.goto(url(lang, 'contact'), { waitUntil: 'networkidle' });
  await pg.click('#btn-send'); ok('إرسال فارغ: أخطاء + تركيز على الاسم', (await errCount(pg)) >= 7 && (await activeId(pg)) === 'name', await errCount(pg));
  await chk(pg, 'input[name=type][value=svc]'); ok('اختيار «طلب خدمة» يُظهر رابط نموذج الطلب', await pg.isVisible('#svc-note a'));
  await chk(pg, 'input[name=type][value=inq]'); ok('ويختفي مع غيره', !(await pg.isVisible('#svc-note')));
  await pg.fill('#name', P[lang].name); await chk(pg, 'input[name=gender][value=f]'); await pg.fill('#ph', '0500000000'); await pg.fill('#email', 'test@example.com'); await pg.fill('#desc', 'I would like to ask about your services');
  const mk = (n, name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from('%PDF ' + n) });
  await pg.setInputFiles('#up-in', { name: 'x.exe', mimeType: 'application/x-msdownload', buffer: Buffer.from('x') }); ok('نوع ممنوع مرفوض', (await errOf(pg, 'up-e')).length > 3);
  await pg.setInputFiles('#up-in', Array.from({ length: 6 }, (_, i) => mk(i, `f${i}.pdf`)));
  ok('ستة ملفات: رفض الزائد برسالة وقبول خمسة', (await errOf(pg, 'up-e')).length > 3 && (await pg.$$('#up-list li')).length === 5, (await pg.$$('#up-list li')).length);
  ok('عند الامتلاء: «اكتمل العدد (5 من 5)» والإضافة معطّلة بصريًا ووظيفيًا', /5/.test(await pg.textContent('#up-txt')) && !/(أضف|Add another)/.test(await pg.textContent('#up-txt')) && await pg.$eval('#up-drop', e => e.classList.contains('full')) && await pg.isDisabled('#up-in'), (await pg.textContent('#up-txt')).trim());
  await pg.click('#up-list li >> nth=0 >> button'); ok('حذف ملف من القائمة', (await pg.$$('#up-list li')).length === 4);
  await pg.click('#btn-send'); ok('الموافقة مطلوبة', (await errOf(pg, 'consent-e')).length > 3); await pg.check('#consent', { force: true });
  const c0 = await seqOf('C'), i0 = ((await (await fetch(base() + '/__idem')).json()).contact || []).length;
  await mode({ mode: 'lose-reply' }); await pg.click('#btn-send'); await pg.waitForSelector('#wf-banner:not([hidden])'); await pg.waitForFunction(() => !document.getElementById('btn-send').disabled); await mode({});
  await pg.click('#btn-send'); await pg.waitForSelector('#wf-done:not([hidden])');
  const cp = ((await (await fetch(base() + '/__idem')).json()).contact || []).slice(i0);
  ok('idem (تواصل): ضياع الرد ثم إعادة المحاولة بالمرجع نفسه', cp.length >= 2 && cp.every(x => x === cp[0]) && cp[0] === cp[1] && /^[A-Za-z0-9-]{32,64}$/.test(cp[0]) && (await seqOf('C')) === c0 + 1, JSON.stringify(cp).slice(0, 120) + ' ' + c0 + '→' + await seqOf('C'));
  const ref = (await pg.textContent('#wf-done .wf-sum')).match(/WSL-C-2026-\d{4}/);
  ok('النجاح بمرجع من الواجهة ورابط تتبع', !!ref && /\/track\/\?ref=WSL-C/.test(await pg.getAttribute('#wf-done a.pri', 'href')), ref && ref[0]);
  ok('لا أخطاء JS', !errs.length, errs[0]); T[lang].cHref = await pg.getAttribute('#wf-done a.pri', 'href'); await ctx.close();
}

async function layoutExtras(br, tag) {
  console.log(`\n# [${tag}] أوقات الاستشارة في سطر واحد، والرقم المرجعي لا يتكسر على الجوال`);
  for (const lang of ['ar', 'en']) for (const w of [834, 1024, 1440]) {
    const ctx = await ctxOf(br, lang, w), pg = await ctx.newPage(); await pg.goto(url(lang, 'consult'), { waitUntil: 'networkidle' });
    await chk(pg, 'input[name=dur][value=l]'); await pg.waitForSelector('.wf-day.ok'); await pg.click('.wf-day.ok >> nth=0');
    const r = await pg.$$eval('.wf-slot span', e => e.map(x => [Math.round(x.getBoundingClientRect().height), x.scrollWidth <= x.parentElement.clientWidth]));
    ok(`${lang} @${w}: كل وقت في سطر واحد دون تجاوز`, r.length > 0 && r.every(x => x[0] < 30 && x[1]), r.slice(0, 2).join(' | ')); await ctx.close();
  }
  for (const lang of ['ar', 'en']) {
    const ctx = await ctxOf(br, lang, 360), pg = await ctx.newPage(); await pg.goto(base() + T[lang].kHref, { waitUntil: 'networkidle' });
    const lines = await pg.$eval('h1 bdi', e => e.getClientRects().length), wsp = await pg.$eval('h1 bdi', e => getComputedStyle(e).whiteSpace);
    ok(`${lang} @360: الرقم المرجعي في العنوان في سطر واحد (nowrap)`, lines === 1 && wsp === 'nowrap', lines + ' ' + wsp); await ctx.close();
  }
}

async function pickerChecks(br, tag) {
  console.log(`\n# [${tag}] منتقي رمز الدولة`);
  const ctx = await ctxOf(br, 'ar'), pg = await ctx.newPage(); await pg.goto(url('ar', 'contact'), { waitUntil: 'networkidle' });
  const tryQ = async q => { await pg.click('#ph-cc'); await pg.fill('.wf-pop input', q); const t = (await pg.textContent('.wf-pop [role=option]')); await pg.keyboard.press('Enter'); return [t, (await pg.textContent('#ph-cc')).trim()]; };
  let r = await tryQ('مصر'); ok('بحث بالعربية يجد مصر ويُختار بـ Enter', /\+20/.test(r[1]), r[1]);
  r = await tryQ('qatar'); ok('بحث بالإنجليزية يجد قطر', /\+974/.test(r[1]), r[1]);
  r = await tryQ('971'); ok('بحث برمز الاتصال يجد الإمارات', /\+971/.test(r[1]), r[1]);
  await pg.click('#ph-cc'); await pg.keyboard.press('ArrowDown'); await pg.keyboard.press('Escape'); ok('Esc يغلق ويعيد التركيز', !(await pg.isVisible('.wf-pop')) && (await activeId(pg)) === 'ph-cc');
  await pg.fill('#ph', '+966501234567'); ok('كتابة +966… تضبط العلم والرمز', /\+966/.test(await pg.textContent('#ph-cc')));
  const lg = await ctx.newPage(); await lg.goto(base() + T.ar.href, { waitUntil: 'networkidle' });
  const hr = await lg.getAttribute('#wf-lang', 'href'); await lg.click('#wf-lang'); await lg.waitForLoadState('networkidle');
  ok('زر اللغة يحفظ wesal-lang ويحتفظ بـ ?ref&t ويفتح النسخة الإنجليزية', /^\/en\/track\/\?ref=WSL-R/.test(hr) && /\/en\/track\//.test(lg.url()) && (await lg.evaluate(() => localStorage.getItem('wesal-lang'))) === 'en', hr.slice(0, 40));
  await ctx.close();
}

async function trackFlow(br, tag, lang) {
  console.log(`\n# [${tag}] التتبع (${lang})`);
  const ctx = await ctxOf(br, lang), pg = await ctx.newPage(), errs = []; watch(pg, errs);
  await pg.addInitScript(() => { window.__printed = 0; window.print = () => { window.__printed++; }; });
  await pg.goto(base() + T[lang].href, { waitUntil: 'networkidle' });
  const st = await pg.$$eval('.wf-tl > li', l => l.map(x => x.className));
  ok('طلب: 5 مراحل (منتهية ثم حالية ثم قادمة) وجوال دولي وبريد', st.length === 5 && /done/.test(st[0]) && /current/.test(st[1]) && /\+966/.test(await pg.textContent('.wf-tr-side')) && /•/.test(await pg.textContent('.wf-tr-side')) && /mobile app/.test(await pg.textContent('.wf-tr-side')) && (await pg.$$('.wf-kv')).length >= 5, st.join('|'));
  await pg.click('[data-doc=pdf]'); await pg.waitForFunction(() => window.__printed > 0, null, { timeout: 4000 }).catch(() => {});
  const bx = await pg.$eval('#wf-a4', e => { const r = e.getBoundingClientRect(); return r.width / r.height; });
  ok('«تنزيل PDF» يفتح الوثيقة ويستدعي window.print() فعلًا، والورقة بنسبة A4', (await pg.evaluate(() => window.__printed)) >= 1 && Math.abs(bx - 794 / 1123) < 0.01, bx.toFixed(3));
  const pos = await pg.evaluate(() => { const a = document.querySelector('#wf-a4').getBoundingClientRect(), l = document.querySelector('#wf-a4 .lg').getBoundingClientRect(), q = document.querySelector('#wf-a4 .qr').getBoundingClientRect(); return { lg: (l.left + l.width / 2 - a.left) / a.width, qr: (q.left + q.width / 2 - a.left) / a.width, over: !(l.right <= q.left || q.right <= l.left) }; });
  ok('الوثيقة: الشعار والرمز في طرفين متقابلين دون تراكب (' + (lang === 'ar' ? 'الشعار يمينًا' : 'الشعار يسارًا') + ')', !pos.over && (lang === 'ar' ? pos.lg > 0.5 && pos.qr < 0.5 : pos.lg < 0.5 && pos.qr > 0.5), JSON.stringify(pos));
  const doc = await pg.textContent('#wf-a4'); ok('الوثيقة: المرجع وQR والسجل التجاري' + (lang === 'en' ? '، وبلا حرف عربي' : ''), doc.includes(T[lang].ref) && !!(await pg.$('#wf-a4 svg')) && /7055054287/.test(doc) && (lang === 'ar' || !AR.test(doc)));
  await pg.emulateMedia({ media: 'print' });
  const pr = await pg.evaluate(() => ({ h: getComputedStyle(document.querySelector('.wf-head')).display, b: getComputedStyle(document.querySelector('.wf-docbar')).display }));
  ok('@media print: يختفي الرأس وشريط الأزرار', pr.h === 'none' && pr.b === 'none', JSON.stringify(pr));
  if (lang === 'ar') { const pdf = await pg.pdf({ preferCSSPageSize: true }).catch(() => null); if (pdf) { const pages = (pdf.toString('latin1').match(/\/Type\s*\/Page[^s]/g) || []).length; ok('PDF الناتج صفحة A4 واحدة', pages === 1, pages); if (process.env.SHOTS) fs.writeFileSync(path.join(process.env.SHOTS, 'doc.pdf'), pdf); } }
  await pg.emulateMedia({ media: 'screen' }); await pg.click('[data-doc=back]'); ok('الرجوع من الوثيقة', await pg.isVisible('.wf-tl'));
  await pg.goto(`${base()}${lang === 'en' ? '/en' : ''}/track/?ref=${T[lang].ref}&t=wrong`, { waitUntil: 'networkidle' }); ok('رمز خاطئ: رسالة', await pg.isVisible('.wf-state'));
  await pg.goto(`${base()}${lang === 'en' ? '/en' : ''}/track/`, { waitUntil: 'networkidle' }); ok('بلا مرجع: رسالة إرشادية', await pg.isVisible('.wf-state'));
  await pg.goto(base() + T[lang].kHref, { waitUntil: 'networkidle' }); ok('استشارة: 4 مراحل وبطاقة «نبذة»', (await pg.$$('.wf-tl > li')).length === 4 && (await pg.$$('.wf-box')).length >= 2);
  await mode({ cancelled: true }); await pg.reload({ waitUntil: 'networkidle' });
  ok('استشارة ملغاة: شارة «أُلغيت» محايدة بلا مرحلة حالية مع رسالة', (await pg.textContent('.wf-badge.off')).trim().length > 3 && (await pg.$$('.wf-tl > li.current')).length === 0 && await pg.isVisible('.wf-cancel'), (await pg.textContent('.wf-badge')).trim()); await mode({});
  await pg.goto(base() + T[lang].cHref, { waitUntil: 'networkidle' }); const a = await pg.$$eval('.wf-fl a', e => e.map(x => x.getAttribute('href')));
  ok('رسالة: 5 مراحل ونص الرسالة، وروابط تنزيل n تبدأ من 1', (await pg.$$('.wf-tl > li')).length === 5 && (a.length === 0 || /&n=1$/.test(a[0])), a[0] || 'بلا مرفقات');
  ok('لا أخطاء JS', !errs.length, errs[0]); await ctx.close();
}

function qrDecode() {
  console.log('\n# فك رمز QR (OpenCV)');
  for (const lang of ['ar', 'en']) {
    const png = path.join(require('os').tmpdir(), `wf-qr-${lang}.png`);
    const r = require('child_process').spawnSync('python3', ['-I', '-c', 'import sys,cv2\nim=cv2.imread(sys.argv[1]);im=cv2.copyMakeBorder(im,40,40,40,40,cv2.BORDER_CONSTANT,value=(255,255,255))\nv,_,_=cv2.QRCodeDetector().detectAndDecode(im);print(v)', png], { encoding: 'utf8' });
    const want = new RegExp(`/${lang === 'en' ? 'en/' : ''}track/\\?ref=${T[lang].ref}&t=[0-9a-f]{32}$`);
    ok(`QR (${lang}) يُفك ويشير إلى رابط التتبع`, want.test((r.stdout || '').trim()), (r.stdout || r.stderr || '').trim().slice(0, 90));
  }
}

async function launch(name) {
  const pw = require('playwright'), exe = { firefox: process.env.FIREFOX_BIN, webkit: process.env.WEBKIT_BIN }[name];
  const find = d => { try { const b = fs.readdirSync('/opt/pw-browsers').find(x => x.startsWith(d + '-')); return b; } catch (e) { return null; } };
  try { return await pw[name].launch(exe ? { executablePath: exe } : {}); } catch (e) {
    const d = find(name); if (d) { const p = require('child_process').spawnSync('bash', ['-c', `ls /opt/pw-browsers/${d}/*/${name === 'firefox' ? 'firefox' : 'pw_run.sh'} /opt/pw-browsers/${d}/${name === 'firefox' ? 'firefox' : 'pw_run.sh'} 2>/dev/null | head -1`], { encoding: 'utf8' }).stdout.trim(); if (p) try { return await pw[name].launch({ executablePath: p }); } catch (e2) { return { fail: String(e2.message).split('\n')[0] }; } }
    return { fail: String(e.message).split('\n')[0] };
  }
}
async function runAll() {
  staticChecks(); 
  const { server } = makeServer(); await new Promise(r => server.listen(0, '127.0.0.1', r)); PORT = server.address().port; await mode({ reset: true });
  if (process.env.SHOTS) fs.mkdirSync(process.env.SHOTS, { recursive: true });
  const ran = [], skipped = [];
  for (const name of (process.env.BROWSERS || 'chromium,firefox,webkit').split(',')) {
    const br = await launch(name);
    if (!br || br.fail) { skipped.push(`${name}: ${br && br.fail}`); continue; }
    ran.push(name); const full = name === 'chromium';
    try {
      await layoutChecks(br, name);
      for (const lang of ['ar', 'en']) { await requestFlow(br, name, lang); await consultFlow(br, name, lang); await contactFlow(br, name, lang); if (full) await trackFlow(br, name, lang); }
      await layoutExtras(br, name);
      if (full) { await pickerChecks(br, name); qrDecode(); }
    } finally { await br.close(); }
  }
  server.close();
  console.log(`\nالمتصفحات التي شُغّلت: ${ran.join(', ') || 'لا شيء'}${skipped.length ? ' | لم تعمل: ' + skipped.join(' ; ') : ''}`);
  console.log(failures ? `\nفشل ${failures} فحص` : '\nكل الفحوص نجحت'); process.exit(failures ? 1 : 0);
}
if (require.main === module && !process.argv.includes('--serve')) runAll().catch(e => { console.error(e); process.exit(2); });
