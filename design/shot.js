const {chromium}=require('playwright');const fs=require('fs');
const dir=process.argv[2], out=process.argv[3];
(async()=>{const b=await chromium.launch();const files=fs.readdirSync(dir).filter(f=>f.endsWith('.html')).sort();
const p=await b.newPage({viewport:{width:1920,height:1080}});const issues=[];
for(const f of files){await p.goto('file://'+dir+'/'+f);await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(250);
 const bad=await p.evaluate(()=>{const r=[];const pg=document.querySelector('.pg');const R=pg.getBoundingClientRect();
  for(const e of pg.querySelectorAll('*')){const b=e.getBoundingClientRect();if(b.width<2||b.height<2)continue;
   if(getComputedStyle(e).position==='absolute'&&(e.classList.contains('strip')))continue;
   if(b.right>R.right+2||b.bottom>R.bottom+2||b.left<R.left-2||b.top<R.top-2){if(e.tagName!=='svg'&&e.closest('svg')===null&&!e.matches('div[style*="inset:0"]'))r.push(e.tagName+'.'+(e.className||'')+' '+Math.round(b.left)+','+Math.round(b.top)+','+Math.round(b.right)+','+Math.round(b.bottom));}}
  // حدود المتن: لا عنصر يخرج عن هوامش الصفحة
  const body=pg.querySelector('.body');if(body){const Bb=body.getBoundingClientRect();
   for(const e of body.querySelectorAll('*')){if(e.closest('svg')&&e.tagName!=='svg')continue;const b=e.getBoundingClientRect();if(b.width<2||b.height<2)continue;
    if(b.left<Bb.left-2||b.right>Bb.right+2)r.push('margin '+e.tagName+' '+Math.round(b.left)+'..'+Math.round(b.right)+' body '+Math.round(Bb.left)+'..'+Math.round(Bb.right));
    if(b.bottom>Bb.bottom+2||b.top<Bb.top-2)r.push('vert '+e.tagName+'.'+(e.className||'')+' '+Math.round(b.top)+'..'+Math.round(b.bottom)+' '+(e.textContent||'').slice(0,20));}}
  // صورة تخرج عن حاويتها
  for(const e of pg.querySelectorAll('img')){const P=e.parentElement.getBoundingClientRect(),b=e.getBoundingClientRect();
   if(b.left<P.left-2||b.right>P.right+2||b.top<P.top-2||b.bottom>P.bottom+2)r.push('imgOut '+e.getAttribute('src'));}
  // تداخل نصي: نص يتجاوز صندوقه
  for(const e of pg.querySelectorAll('div,span,b,p,h1')){if(e.children.length===0&&e.scrollWidth>e.clientWidth+3&&getComputedStyle(e).overflow!=='visible')r.push('overflowText '+e.textContent.slice(0,30));}
  return r.slice(0,8);});
 if(bad.length)issues.push(f+': '+bad.join(' | '));
 await p.screenshot({path:out+'/'+f.replace('.html','.png')});}
console.log(issues.join('\n')||'no overflow');await b.close();})();
