/* ==========================================================================
 *  وصال: فحص الصفحة الرئيسية (/homepage/ بالعربية و/homepage/en/ بالإنجليزية) في المتصفح
 *
 *  على نسخة محلية فقط، بلا قاعدة بيانات. من جذر المستودع:
 *      php -S 127.0.0.1:8080 &
 *      NODE_PATH="$(npm root -g)" node tools/check-homepage-ui.js
 *  ولحفظ لقطات للمراجعة البصرية: SHOTS=/مسار/مجلد node tools/check-homepage-ui.js
 *
 *  يتحقق من (للنسختين معًا):
 *    - التحميل: بلا أخطاء طرفية ولا طلبات فاشلة، وعنوان رئيسي واحد، واللغة والاتجاه
 *    - SEO: canonical وhreflang (ar وen وx-default) وOpen Graph وJSON-LD ببيانات الجهة الحقيقية
 *    - النصوص: بلا شرطات طويلة أو قصيرة، والإنجليزية بلا حرف عربي، وقسم «أعمال نفّذناها» غير موجود
 *    - الروابط: النماذج والمساعد والخصوصية والشروط، والجوال tel:، وشارتا السجل والعنوان بتلميح وaria-label
 *    - الأكورديون: الخدمات (واحدة مفتوحة دائمًا) والأسئلة (aria-expanded صحيح وأسهم لوحة المفاتيح)
 *    - زر اللغة: يبدّل بين / و/en/ ويحفظ الاختيار فيعيد الزائر إلى نسخته
 *    - الرأس: يتحول كبسولة عند التمرير
 *    - قائمة الجوال: تُفتح بزرها وتُغلق بـEsc وبالنقر خارجها، وتحبس التركيز وتعيده
 *    - الحركة: تعمل افتراضيًا، وتتوقف بزر الإيقاف (ويُحفظ) وبتفضيل «تقليل الحركة»
 *    - لا تمرير أفقي من 320 إلى 2560
 *    - الوضع الداكن: تباين النصوص الرئيسية 4.5 على الأقل
 * ========================================================================== */

const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) {
  console.error('يعمل على خادم محلي فقط (BASE=http://127.0.0.1:PORT).');
  process.exit(2);
}
const SHOTS = process.env.SHOTS || '';
if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

const PAGES = {
  ar: { url: `${BASE}/homepage/?nolang`, file: 'homepage/index.html', dir: 'rtl', canonical: 'https://wesalinnovation.sa/', other: '/en/', req: '/request/', consult: '/consult/', contact: '/contact/', services: 3, faqs: 7, tip: ['رقم السجل التجاري', 'العنوان المختصر'] },
  en: { url: `${BASE}/homepage/en/?nolang`, file: 'homepage/en/index.html', dir: 'ltr', canonical: 'https://wesalinnovation.sa/en/', other: '/', req: '/en/request/', consult: '/en/consult/', contact: '/en/contact/', services: 3, faqs: 7, tip: ['CR number', 'Short address'] },
};
const ROOT = path.join(__dirname, '..');

let passed = 0, failed = 0;
const check = (name, ok, extra = '') => { ok ? passed++ : failed++; console.log(`  ${ok ? '✓' : '✗'} ${name}${extra && !ok ? '  | ' + extra : ''}`); };
const settle = (page, ms = 500) => page.waitForTimeout(ms);
const looping = page => page.evaluate(() => document.getAnimations().filter(a => a.playState === 'running' && a.effect && a.effect.getComputedTiming().iterations === Infinity).length);

async function open(browser, p, opts = {}) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, ...opts });
  const page = await ctx.newPage();
  const problems = [];
  page.on('console', m => { if (m.type() === 'error') problems.push('console: ' + m.text()); });
  page.on('pageerror', e => problems.push('pageerror: ' + e.message));
  page.on('response', r => { if (r.url().startsWith(BASE) && r.status() >= 400) problems.push(`${r.status()} ${r.url()}`); });
  page.on('requestfailed', r => { if (r.url().startsWith(BASE)) problems.push('failed: ' + r.url()); });
  await page.goto(p.url, { waitUntil: 'load' });
  await settle(page);
  return { ctx, page, problems };
}

/* تباين WCAG بين لون النص والخلفية الفعلية (يصعد في الآباء حتى أول خلفية معتمة) */
const contrastOf = (page, selectors) => page.evaluate(sels => {
  const parse = s => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).map(Number); return [p[0], p[1], p[2], p[3] === undefined ? 1 : p[3]]; };
  const lum = c => { const f = c.slice(0, 3).map(v => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; };
  const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
  const bgOf = el => { for (let e = el; e; e = e.parentElement) { const c = getComputedStyle(e); const g = c.backgroundImage.match(/rgba?\([^)]+\)/g); if (g && /gradient/.test(c.backgroundImage)) return parse(g[0]); const b = parse(c.backgroundColor); if (b && b[3] > .9) return b; } return [255, 255, 255, 1]; };
  return sels.map(s => { const el = document.querySelector(s); if (!el) return [s, 0]; return [s, ratio(parse(getComputedStyle(el).color), bgOf(el))]; });
}, selectors);

(async () => {
  const browser = await chromium.launch();

  for (const [code, P] of Object.entries(PAGES)) {
    const tag = code === 'ar' ? 'العربية' : 'English';
    const src = fs.readFileSync(path.join(ROOT, P.file), 'utf8');
    console.log(`\n[${tag}] التحميل والبنية والنصوص:`);
    {
      const { ctx, page, problems } = await open(browser, P);
      check('بلا أخطاء طرفية ولا طلبات فاشلة', problems.length === 0, problems.join(' | '));
      check('عنوان رئيسي واحد', (await page.locator('h1').count()) === 1);
      check('اللغة والاتجاه', (await page.getAttribute('html', 'lang')) === code && (await page.getAttribute('html', 'dir')) === P.dir);
      check('رابط تخطي إلى المحتوى أول ما يُركَّز', await (async () => { await page.keyboard.press('Tab'); return page.evaluate(() => document.activeElement.className === 'skip'); })());
      check('عناصر دلالية: header وnav وmain وfooter', await page.evaluate(() => ['header', 'nav', 'main', 'footer'].every(t => document.querySelector(t))));
      const canonical = await page.getAttribute('link[rel=canonical]', 'href');
      check('canonical على عنوان الجذر النهائي', canonical === P.canonical, canonical);
      const hl = await page.$$eval('link[rel=alternate][hreflang]', ls => ls.map(l => l.hreflang + '=' + l.href).sort());
      check('hreflang: ar وen وx-default', hl.join() === ['ar=https://wesalinnovation.sa/', 'en=https://wesalinnovation.sa/en/', 'x-default=https://wesalinnovation.sa/'].sort().join(), hl.join(' '));
      check('Open Graph: العنوان والوصف والصورة', await page.evaluate(() => ['og:title', 'og:description', 'og:image', 'og:url'].every(k => document.querySelector(`meta[property="${k}"]`))));
      const ld = await page.$$eval('script[type="application/ld+json"]', s => s.map(x => JSON.parse(x.textContent)));
      const o = ld[0] || {};
      const flat = JSON.stringify(o);
      check('JSON-LD منظمة بالبيانات الحقيقية', o['@type'] === 'Organization' && ['7055054287', 'ABDB7450', '+966500039204', 'info@wesalinnovation.sa'].every(v => flat.includes(v)), flat.slice(0, 120));
      check('بلا وعد زمني (24 ساعة) ولا عدد خطوات للنموذج', !/24\s*(ساعة|hours?)|أربع خطوات|4 خطوات|four (short )?steps|4 steps/i.test(src), (src.match(/24\s*(ساعة|hours?)|أربع خطوات|four (short )?steps/i) || [''])[0]);
      check('جواب الخصوصية: معالجة الطلب والتواصل (لا «فقط»)', code === 'ar' ? src.includes('نستخدمها لمعالجة طلبك والتواصل معك') : src.includes('We use it to process your request and contact you'));
      check('بلا وعد بمدة في أي نص ظاهر (ساعات/أيام/دقائق ما عدا ساعات العمل)', !/(within|خلال)\s+\d+\s*(hours?|days?|ساعة|ساعات|يوم|أيام|دقيقة)/i.test(src));
      check('بلا تعليقات HTML ولا إحالة إلى مواد الدستور في المصدر', !/<!--/.test(src) && !/م\.\s?\d+/.test(src));
      check('بلا شرطة طويلة أو قصيرة في الصفحة', !/[\u2013\u2014]/.test(src));
      if (code === 'en') check('الإنجليزية بلا حرف عربي في مصدر الصفحة', !/[\u0600-\u06FF]/.test(src.replace(/<!--[\s\S]*?-->/g, '')), (src.match(/[\u0600-\u06FF]+/) || [''])[0]);
      else check('الأرقام لاتينية (لا أرقام هندية)', !/[\u0660-\u0669\u06F0-\u06F9]/.test(src));
      check('قسم «أعمال نفّذناها» غير موجود ولا رابط إليه', (await page.locator('#stories').count()) === 0 && (await page.locator('a[href="#stories"]').count()) === 0);
      check('ثلاث خدمات و7 أسئلة', (await page.locator('.rowbtn').count()) === P.services && (await page.locator('.faqbtn').count()) === P.faqs);
      const hrefs = await page.$$eval('a[href]', as => as.map(a => a.getAttribute('href')));
      check('روابط النماذج الثلاثة بنسخة اللغة', [P.req, P.consult, P.contact].every(h => hrefs.includes(h)), hrefs.filter(h => h.startsWith('/')).join(' '));
      check('الخصوصية والشروط إلى المساعد', hrefs.includes('/chat#privacy') && hrefs.includes('/chat#terms'));
      const tel = await page.$$eval('a[href^="tel:"]', as => as.map(a => a.getAttribute('href')));
      check('الجوال رابط اتصال tel:', tel.join() === 'tel:+966500039204', tel.join());
      const chips = await page.$$eval('.lc', as => as.map(a => [a.getAttribute('data-tip'), a.getAttribute('aria-label'), a.textContent.replace(/\s+/g, '')]));
      check('شارتا السجل والعنوان: data-tip وaria-label كامل', chips.length === 2 && chips[0][0] === P.tip[0] && chips[1][0] === P.tip[1] && chips[0][1].includes('7055054287') && chips[1][1].includes('ABDB7450'), JSON.stringify(chips));
      const broken = await page.evaluate(async () => { await Promise.all([...document.images].map(i => i.loading === 'lazy' ? (i.scrollIntoView(), new Promise(r => setTimeout(r, 60))) : 0)); scrollTo(0, 0); await new Promise(r => setTimeout(r, 400)); return [...document.images].filter(i => i.complete && i.naturalWidth === 0).map(i => i.src); });
      check('كل الصور تُحمَّل', broken.length === 0, broken.join(' '));
      check('كل صورة بأبعاد width/height والتحميل الكسول تحت الطية', await page.evaluate(() => [...document.images].every(i => i.getAttribute('width') && i.getAttribute('height')) && [...document.querySelectorAll('main section ~ section img, footer img')].every(i => i.loading === 'lazy')));
      const logoW = [];
      for (const w of [320, 360, 390, 768, 1280]) {
        await page.setViewportSize({ width: w, height: 800 }); await settle(page, 100);
        const ws = await page.evaluate(() => ['.brand img.logo-c', '.foot-brand img'].map(s => Math.round(document.querySelector(s).getBoundingClientRect().width)));
        if (ws.some(x => x < 160)) logoW.push(`${w}:${ws.join('/')}`);
      }
      check('عرض الشعار الأفقي (الرأس والتذييل) 160px فأكثر عند 320 إلى 1280', logoW.length === 0, logoW.join(' '));
      check('الرأس لا يكسر عند 320 (بلا تمرير أفقي وأزرار ظاهرة)', await (async () => { await page.setViewportSize({ width: 320, height: 800 }); await settle(page, 100); return page.evaluate(() => { const r = document.querySelector('#menuBtn').getBoundingClientRect(), l = document.querySelector('#langBtn').getBoundingClientRect(), b = document.querySelector('.brand').getBoundingClientRect(); return r.left >= 0 && r.right <= 320 && l.left >= 0 && l.right <= 320 && b.left >= 0 && b.right <= 320 && (l.right <= b.left || l.left >= b.right) && document.documentElement.scrollWidth <= 320; }); })());
      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `home-${code}-desktop.png`), fullPage: true });
      await ctx.close();
    }

    console.log(`\n[${tag}] الأكورديون:`);
    {
      const { ctx, page } = await open(browser, P);
      const st = () => page.$$eval('.rowbtn', bs => bs.map(b => b.getAttribute('aria-expanded') + (document.getElementById(b.getAttribute('aria-controls')).hidden ? 'h' : 'v')));
      check('الخدمة الأولى مفتوحة والباقي مغلق', (await st()).join() === 'truev,falseh,falseh', (await st()).join());
      await page.click('#sb1');
      check('فتح الثانية يغلق الأولى', (await st()).join() === 'falseh,truev,falseh', (await st()).join());
      await page.click('#sb1', { force: true });
      check('واحدة تبقى مفتوحة دائمًا (aria-disabled على المفتوحة)', (await st()).join() === 'falseh,truev,falseh' && (await page.getAttribute('#sb1', 'aria-disabled')) === 'true');
      const cards = await page.$$eval('#sp0 .item', n => n.length);
      check('الخدمة الأولى بتسع بطاقات', cards === 9, String(cards));
      const hx = await page.evaluate(() => {
        const box = q => document.querySelector(q).getBoundingClientRect(), img = document.querySelector('.hx-pic img');
        return { text: document.querySelector('.hx-sr').textContent, seen: box('.hx-sr').width, title: box('.hx-ti').width, pic: img.complete && img.naturalWidth > 0, cards: document.querySelectorAll('.hx .gc, .mlist').length };
      });
      check('عنوان البطل مرسوم مرة واحدة ونصه لقارئ الشاشة', hx.text.length > 10 && hx.seen <= 1 && hx.title > 200, JSON.stringify(hx));
      check('صورة البطل محمّلة، ولا بطاقات خدمات فيه', hx.pic && hx.cards === 0, JSON.stringify(hx));
      const fa = () => page.$$eval('.faqbtn', bs => bs.map(b => b.getAttribute('aria-expanded') + (document.getElementById(b.getAttribute('aria-controls')).hidden ? 'h' : 'v')));
      const a0 = await fa();
      check('السؤال الأول مفتوح والباقي مغلق', a0[0] === 'truev' && a0.slice(1).every(x => x === 'falseh'), a0.join());
      await page.focus('#fb0'); await page.keyboard.press('ArrowDown');
      check('السهم لأسفل ينقل التركيز للسؤال التالي', await page.evaluate(() => document.activeElement.id === 'fb1'));
      await page.keyboard.press('Enter');
      const a1 = await fa();
      check('Enter يفتح السؤال ويصحّح aria-expanded', a1[1] === 'truev' && a1[0] === 'truev', a1.join());
      await page.keyboard.press('Space');
      check('Space يغلقه', (await fa())[1] === 'falseh');
      await page.focus('#fb0'); await page.keyboard.press('ArrowUp');
      check('ArrowUp من أول سؤال يلتف إلى الأخير', await page.evaluate(() => document.activeElement.id === 'fb6'));
      await page.focus('#fb6'); await page.keyboard.press('ArrowDown');
      check('ArrowDown من الأخير يلتف إلى الأول', await page.evaluate(() => document.activeElement.id === 'fb0'));
      await page.keyboard.press('End');
      check('End إلى آخر سؤال، وHome إلى الأول', await (async () => { const e = await page.evaluate(() => document.activeElement.id); await page.keyboard.press('Home'); return e === 'fb6' && (await page.evaluate(() => document.activeElement.id)) === 'fb0'; })());
      await ctx.close();
    }

    console.log(`\n[${tag}] اللغة والرأس:`);
    {
      const { ctx, page } = await open(browser, P);
      await page.click('#langBtn');
      await page.waitForLoadState('load');
      const to = new URL(page.url());
      check(`زر اللغة ينقل إلى ${P.other}`, to.pathname === (code === 'ar' ? '/homepage/en/' : '/homepage/') || to.pathname === P.other, to.pathname);
      check('ويحفظ الاختيار', (await page.evaluate(() => localStorage.getItem('wesal-lang'))) === (code === 'ar' ? 'en' : 'ar'));
      await page.goto(P.url.replace('?nolang', ''), { waitUntil: 'load' }); await settle(page, 300);
      check('الزائر العائد يُحوَّل إلى نسخته المحفوظة', new URL(page.url()).pathname === P.other, page.url());
      await page.goto(P.url.replace('?nolang', '') + '#faq', { waitUntil: 'load' }); await settle(page, 300);
      check('التحويل يحتفظ بالـhash', new URL(page.url()).hash === '#faq' && new URL(page.url()).pathname === P.other, page.url());
      await page.goto(P.url.replace('?nolang', ''), { waitUntil: 'load', referer: BASE + '/x' }); await settle(page, 300);
      check('لا تحويل إذا جاء الزائر من الموقع نفسه (لا يُحبس زر الرجوع)', new URL(page.url()).pathname === new URL(P.url).pathname, page.url());
      await ctx.close();
    }
    {
      const { ctx, page } = await open(browser, P);
      await page.focus('.lc:nth-child(2)'); await page.hover('.lc:nth-child(1)');
      /* الانتقال 0.2s: ننتظر القيمتين المتوقعتين (1 للمُحوَّم عليها و0 للأخرى) بدل مدة ثابتة؛ وإن لم تصلا يفشل الفحص */
      const tipOp = () => page.$$eval('.lc', as => as.map(a => getComputedStyle(a, '::after').opacity));
      await page.waitForFunction(() => { const o = [...document.querySelectorAll('.lc')].map(a => getComputedStyle(a, '::after').opacity); return o[0] === '1' && o[1] === '0'; }, null, { timeout: 5000 }).catch(() => {});
      const tips = await tipOp();
      check('شارتان: تلميح واحد فقط عند التحويم مع تركيز الأخرى', tips[0] === '1' && tips[1] === '0', tips.join());
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' })); await settle(page, 300);
      const pill = () => page.evaluate(() => document.getElementById('hdr').classList.contains('is-pill'));
      const before = await pill();
      await page.evaluate(() => window.scrollTo({ top: 600, behavior: 'instant' })); await settle(page, 400);
      const mid = await pill();
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' })); await settle(page, 400);
      check('الرأس لاصق ويتحول كبسولة عند التمرير ويعود', !before && mid && !(await pill()));
      const top = await page.evaluate(() => { window.scrollTo(0, 900); return new Promise(r => setTimeout(() => r(document.getElementById('hdr').getBoundingClientRect().top), 300)); });
      check('الرأس يبقى ظاهرًا أعلى الشاشة', top === 0, String(top));
      await ctx.close();
    }
  }

  console.log('\nبلا JavaScript (لا تمرير أفقي ولا حجب):');
  for (const [code, P] of Object.entries(PAGES)) {
    const bad = [];
    for (const w of [320, 360, 390, 768]) {
      const ctx = await browser.newContext({ viewport: { width: w, height: 800 }, javaScriptEnabled: false });
      const page = await ctx.newPage(); await page.goto(P.url, { waitUntil: 'load' });
      const sw = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      if (sw > 0) bad.push(`${w}:+${sw}`);
      await ctx.close();
    }
    check(`[${code}] بلا سكربت: لا تمرير أفقي`, bad.length === 0, bad.join(' '));
  }

  console.log('\nقائمة الجوال (390):');
  for (const [code, P] of Object.entries(PAGES)) {
    const { ctx, page } = await open(browser, P, { viewport: { width: 390, height: 844 }, hasTouch: true });
    const isOpen = () => page.evaluate(() => !document.getElementById('menuPanel').hidden);
    check(`[${code}] حلقة التركيز على الخلفية الفاتحة #5039a8 (تباين 3:1 فأكثر مع الأبيض)`, await (async () => { await page.keyboard.press('Tab'); await page.keyboard.press('Tab'); const c = await page.evaluate(() => getComputedStyle(document.activeElement).outlineColor); const m = c.match(/\d+/g).map(Number); const f = m.map(v => { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); const L = .2126 * f[0] + .7152 * f[1] + .0722 * f[2]; return 1.05 / (L + .05) >= 3; })());
    check(`[${code}] زر القائمة ظاهر والتنقل المضمّن مخفي`, await page.locator('#menuBtn').isVisible() && !(await page.locator('header .nav').isVisible()));
    await page.click('#menuBtn');
    check(`[${code}] الزر يفتح القائمة ويضبط aria-expanded`, (await isOpen()) && (await page.getAttribute('#menuBtn', 'aria-expanded')) === 'true');
    check(`[${code}] التركيز ينتقل إلى القائمة`, await page.evaluate(() => document.getElementById('menuPanel').contains(document.activeElement)));
    const tabs = [];
    for (let i = 0; i < 9; i++) { await page.keyboard.press('Tab'); tabs.push(await page.evaluate(() => { const a = document.activeElement; return a.closest('#menuPanel') ? 'p' : a.closest('header') ? 'h' : 'x'; })); }
    check(`[${code}] التركيز محبوس في الرأس والقائمة`, !tabs.includes('x'), tabs.join(''));
    await page.keyboard.press('Escape');
    check(`[${code}] Esc يغلقها ويعيد التركيز للزر`, !(await isOpen()) && (await page.evaluate(() => document.activeElement.id)) === 'menuBtn');
    await page.click('#menuBtn');
    await page.mouse.click(200, 830);
    check(`[${code}] النقر خارج البطاقة يغلقها`, !(await isOpen()));
    await page.click('#menuBtn'); await page.click('#menuPanel a[href="#faq"]'); await page.waitForFunction(() => scrollY > 500, null, { timeout: 5000 }).catch(() => {}); await settle(page, 200);
    check(`[${code}] النقر على رابط يغلقها وينتقل`, !(await isOpen()) && (await page.evaluate(() => scrollY)) > 500);
    if (SHOTS && code === 'ar') { await page.click('#menuBtn'); await page.screenshot({ path: path.join(SHOTS, 'home-ar-menu.png') }); }
    await ctx.close();
  }

  console.log('\nالحركة:');
  for (const [code, P] of Object.entries(PAGES)) {
    {
      const { ctx, page } = await open(browser, P);
      check(`[${code}] الحركة المستمرة تعمل افتراضيًا`, (await looping(page)) > 0);
      await page.click('#moBtn'); await settle(page, 200);
      check(`[${code}] زر الإيقاف يوقفها ويُحفظ`, (await looping(page)) === 0 && (await page.getAttribute('#moBtn', 'aria-pressed')) === 'true' && (await page.evaluate(() => localStorage.getItem('wesal-motion'))) === 'off');
      await page.reload({ waitUntil: 'load' }); await settle(page, 300);
      check(`[${code}] والإيقاف يبقى بعد إعادة التحميل`, (await looping(page)) === 0);
      await ctx.close();
    }
    {
      const { ctx, page } = await open(browser, P, { reducedMotion: 'reduce' });
      const running = await page.evaluate(() => document.getAnimations().filter(a => a.playState === 'running').length);
      check(`[${code}] تفضيل «تقليل الحركة» يوقف كل الرسوم`, running === 0, String(running));
      await ctx.close();
    }
  }

  console.log('\nلا تمرير أفقي (من 320 إلى 2560):');
  for (const [code, P] of Object.entries(PAGES)) {
    const { ctx, page } = await open(browser, P);
    const bad = [];
    for (const w of [320, 360, 390, 414, 600, 768, 900, 960, 1024, 1280, 1440, 1920, 2560]) {
      await page.setViewportSize({ width: w, height: 900 }); await settle(page, 120);
      const o = await page.evaluate(() => Math.max(document.documentElement.scrollWidth, document.body.scrollWidth) - innerWidth);
      if (o > 0) bad.push(`${w}:+${o}`);
    }
    check(`[${code}] بلا تمرير أفقي عند 13 عرضًا`, bad.length === 0, bad.join(' '));
    await ctx.close();
  }

  console.log('\nالوضع الداكن والفاتح (تباين النصوص الرئيسية):');
  const SEL = ['.about p', '.about h2', '.step-s', '.step-t', '.ans', '.faqbtn', '.navl', '.lead', '.row-s', '.it-s', '.cta-tx p', '.fl', '.fc li span', '.mo-btn'];
  for (const scheme of ['light', 'dark']) {
    for (const [code, P] of Object.entries(PAGES)) {
      const { ctx, page } = await open(browser, P, { colorScheme: scheme, reducedMotion: 'reduce' });
      await page.evaluate(() => { document.querySelectorAll('.ans').forEach(a => a.hidden = false); });
      const r = (await contrastOf(page, SEL)).filter(([, v]) => v < 4.5);
      check(`[${code}] ${scheme}: كل النصوص المفحوصة 4.5 فأكثر`, r.length === 0, r.map(([s, v]) => `${s}=${v.toFixed(1)}`).join(' '));
      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `home-${code}-${scheme}.png`), fullPage: true });
      await ctx.close();
    }
  }

  await browser.close();
  console.log(`\n${failed ? '✗' : '✓'} ${passed} نجح، ${failed} فشل`);
  process.exit(failed ? 1 : 0);
})();
