// node build.js  -> profile.html + profile.pdf
const fs = require('fs'), path = require('path');
const puppeteer = require('C:/Users/Abrar/Desktop/A/aqar/node_modules/puppeteer-core');
const D = __dirname;
const C = require(path.join(D, 'content.js'));
const clean = s => String(s ?? '')
  .replace(/[\u064B-\u0652\u0670\u0640]/g, '')   // no tashkeel / tatweel
  .replace(/\s*[\u2014\u2013]\s*/g, '، ')          // no long dashes
  .replace(/[\u2192\u2190\u21D2\u2022\u25CF\u2605\u2713\u2714]/g, '');
const esc = s => clean(s).replace(/&/g,'&amp;').replace(/</g,'&lt;');
const img = f => 'file:///' + path.join(D, process.env.SMALL ? 'small/' + f : f).replace(/\\/g, '/');

// expand into physical pages
const pages = []; // {kind, ...}
pages.push({ kind: 'cover' });
pages.push({ kind: 'toc' });
for (const p of C.intro) pages.push({ kind: 'text', ...p });
for (const part of C.parts) {
  pages.push({ kind: 'divider', part });
  part.firstPage = pages.length + 1;
  let half = [];
  const flush = () => { if (half.length) { pages.push({ kind: 'half', part, items: half }); half = []; } };
  for (const s of part.sections) {
    if (s.half) { half.push(s); if (half.length === 2) flush(); }
    else { flush(); pages.push({ kind: 'full', part, s }); }
  }
  flush();
}
if (C.closing) pages.push({ kind: 'text', ...C.closing });
// page numbers for toc
pages.forEach((p, i) => { p.no = i + 1; if (p.kind === 'divider') p.part.pageNo = i + 1; });

const header = p => `<div class="hd"><span>${esc(C.brand)}</span><span>${esc(p.part ? p.part.title : C.docTitle)}</span></div>`;
const footer = p => `<div class="ft"><span>${esc(C.docTitle)}</span><span>${p.no}</span></div>`;
const feats = (list, cls='') => list && list.length ? `<div class="feats ${cls}">${list.map(f => Array.isArray(f) ? `<div class="f"><b>${esc(f[0])}</b><span>${esc(f[1])}</span></div>` : `<div class="f"><span>${esc(f)}</span></div>`).join('')}</div>` : '';

const render = p => {
  switch (p.kind) {
    case 'cover': return `<section class="page cover"><div class="cv-top"><div class="cv-brand">${esc(C.brand)}</div><div class="cv-sub">${esc(C.tagline)}</div></div>
      <div class="cv-mid"><div class="cv-title">${esc(C.docTitle)}</div><div class="cv-desc">${esc(C.coverText)}</div></div>
      <div class="cv-bot"><span>${esc(C.edition)}</span></div></section>`;
    case 'toc': {
      const rows = C.intro.map((t, i) => `<div class="tr"><span>${esc(t.title)}</span><span>${3 + i}</span></div>`).join('') +
        C.parts.map(pt => `<div class="tr part"><span>${esc(pt.title)}</span><span>${pt.pageNo}</span></div>`).join('');
      return `<section class="page">${header(p)}<h1 class="pt">المحتويات</h1><div class="toc">${rows}</div>${footer(p)}</section>`;
    }
    case 'text': return `<section class="page">${header(p)}<h1 class="pt">${esc(p.title)}</h1><div class="prose">${p.body.map(b => typeof b === 'string' ? `<p>${esc(b)}</p>` : b.h ? `<h3>${esc(b.h)}</h3>` : b.list ? feats(b.list, 'tight') : '').join('')}</div>${footer(p)}</section>`;
    case 'divider': return `<section class="page divider"><div class="dv-num">${esc(p.part.num)}</div><div class="dv-title">${esc(p.part.title)}</div><div class="dv-text">${esc(p.part.intro)}</div>
      <div class="dv-list">${p.part.sections.map(s => `<span>${esc(s.title)}</span>`).join('')}</div></section>`;
    case 'full': { const s = p.s; return `<section class="page">${header(p)}<div class="kicker">${esc(s.kicker || p.part.title)}</div><h2>${esc(s.title)}</h2>
      <div class="shot${/^(f_|d_|c_|s_|cl|a_)/.test(s.id)?" crop":" auto"}"><img src="${img(s.shot)}"></div><p class="lead">${esc(s.intro)}</p>${feats(s.features)}${footer(p)}</section>`; }
    case 'half': return `<section class="page">${header(p)}${p.items.map(s => `<div class="hb"><div class="kicker">${esc(s.kicker || p.part.title)}</div><h2 class="sm">${esc(s.title)}</h2>
      <div class="shot sm${/^(f_|d_|c_|s_|cl|a_)/.test(s.id)?" crop":""}"><img src="${img(s.shot)}"></div><p class="lead sm">${esc(s.intro)}</p>${feats(s.features, 'sm')}</div>`).join('')}${footer(p)}</section>`;
  }
};

const html = `<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
@page { size: A4; margin: 0 }
* { box-sizing: border-box; margin: 0; padding: 0 }
body { font-family: 'IBM Plex Sans Arabic', sans-serif; color: #1f2a2e; font-size: 10.2pt; line-height: 1.75; -webkit-print-color-adjust: exact; print-color-adjust: exact }
.page { width: 210mm; height: 297mm; padding: 20mm 17mm 18mm; position: relative; overflow: hidden; page-break-after: always }
.hd { position: absolute; top: 9mm; right: 17mm; left: 17mm; display: flex; justify-content: space-between; font-size: 8pt; color: #7b8a8f; border-bottom: 0.3mm solid #e3e9ea; padding-bottom: 2mm }
.ft { position: absolute; bottom: 8mm; right: 17mm; left: 17mm; display: flex; justify-content: space-between; font-size: 8pt; color: #7b8a8f }
.kicker { color: #126b61; font-size: 8.5pt; font-weight: 600; margin-top: 2mm }
h2 { font-size: 17pt; font-weight: 700; color: #10272a; margin: 0.5mm 0 4mm; line-height: 1.35 }
h2.sm { font-size: 13pt; margin-bottom: 2.5mm }
.shot { border: 0.3mm solid #d9e2e3; border-radius: 2mm; overflow: hidden; height: 148mm; background: #f4f7f7 }
.shot img { width: 100%; display: block }
.shot.sm { height: 84mm }
.shot.auto { height: auto }
.shot.crop { position: relative }
.shot.crop img { position: absolute; top: 0; right: 0; width: 124% }
.lead { margin: 5mm 0 4mm; font-size: 10.5pt; color: #2c3a3e }
.lead.sm { margin: 3mm 0 2mm; font-size: 9.4pt; line-height: 1.65 }
.feats { display: grid; grid-template-columns: 1fr 1fr; column-gap: 7mm }
.feats .f { padding: 2.2mm 0; border-top: 0.3mm solid #e3e9ea; font-size: 9.3pt; line-height: 1.6 }
.feats .f b { display: block; color: #126b61; font-weight: 600; font-size: 9.6pt }
.feats.sm .f { padding: 1.4mm 0; font-size: 8.6pt; line-height: 1.5 }
.feats.sm .f b { font-size: 8.8pt; display: inline; margin-left: 1.5mm }
.feats.tight { margin: 2mm 0 4mm }
.hb { height: 128mm; margin-bottom: 4mm }
.hb + .hb { border-top: 0.3mm solid #e3e9ea; padding-top: 3mm }
.pt { font-size: 22pt; color: #10272a; margin: 6mm 0 7mm; font-weight: 700 }
.prose p { margin-bottom: 3.6mm; font-size: 10.6pt; line-height: 1.9; text-align: justify }
.prose h3 { font-size: 12pt; color: #126b61; margin: 5mm 0 2mm; font-weight: 600 }
.toc .tr { display: flex; justify-content: space-between; padding: 3mm 0; border-bottom: 0.3mm solid #e3e9ea; font-size: 11pt }
.toc .tr.part { font-weight: 600 }
.cover { background: #126b61; color: #fff; padding: 30mm 22mm; display: flex; flex-direction: column; justify-content: space-between }
.cv-brand { font-size: 34pt; font-weight: 700 }
.cv-sub { font-size: 12pt; opacity: .85; margin-top: 2mm }
.cv-title { font-size: 24pt; font-weight: 600; border-top: 0.4mm solid rgba(255,255,255,.4); padding-top: 8mm }
.cv-desc { font-size: 11.5pt; opacity: .9; margin-top: 5mm; max-width: 140mm; line-height: 1.9 }
.cv-bot { font-size: 10pt; opacity: .8 }
.divider { background: #f2f6f6; padding: 45mm 22mm }
.dv-num { color: #126b61; font-size: 12pt; font-weight: 600 }
.dv-title { font-size: 28pt; font-weight: 700; color: #10272a; margin: 3mm 0 7mm }
.dv-text { font-size: 11.5pt; line-height: 1.95; color: #33464a; max-width: 160mm }
.dv-list { margin-top: 12mm; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 2mm 6mm; font-size: 9.5pt; color: #4b5d61 }
.dv-list span { border-top: 0.3mm solid #d5dfe0; padding-top: 1.5mm }
</style></head><body>${pages.map(render).join('\n')}</body></html>`;
fs.writeFileSync(path.join(D, 'profile.html'), html);
// sanity: any leftover diacritics in generated text?
const leftovers = html.match(/[\u064B-\u0652]/g); if (leftovers) console.log('diacritics left:', leftovers.length);
(async () => {
  const b = await puppeteer.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: 'new', args: ['--allow-file-access-from-files'] });
  const pg = await b.newPage();
  await pg.goto('file:///' + path.join(D, 'profile.html').replace(/\\/g, '/'), { waitUntil: 'networkidle0', timeout: 180000 });
  await pg.evaluate(async () => { await document.fonts.ready; });
  // overflow check
  const over = await pg.evaluate(() => [...document.querySelectorAll('.page')].map((p, i) => { const ft = p.querySelector('.ft'); const lim = ft ? ft.offsetTop : p.clientHeight; let max = 0; p.querySelectorAll('.lead,.feats,.prose,.hb,.toc').forEach(e => { max = Math.max(max, e.offsetTop + e.offsetHeight); }); return max > lim - 2 ? i + 1 : null; }).filter(Boolean));
  if (over.length) console.log('overflow pages:', over.join(','));
  await pg.pdf({ path: path.join(D, process.env.SMALL ? 'profile_small.pdf' : (C.outFile || 'profile.pdf')), format: 'A4', printBackground: true, preferCSSPageSize: true });
  await b.close(); console.log('pages:', pages.length);
})();
