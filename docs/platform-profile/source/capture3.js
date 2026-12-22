// usage: node capture.js jobs.json outdir
const puppeteer = require('C:/Users/Abrar/Desktop/A/aqar/node_modules/puppeteer-core');
const fs = require('fs'); const path = require('path');
const BASE = 'http://127.0.0.1:8010';
const [,, jobsFile, outDir] = process.argv;
const jobs = JSON.parse(fs.readFileSync(jobsFile, 'utf8'));
const byUser = {};
for (const j of jobs) (byUser[j.user ?? 'guest'] ||= []).push(j);
const results = fs.existsSync(path.join(outDir,'results.json')) ? JSON.parse(fs.readFileSync(path.join(outDir,'results.json'),'utf8')) : {};
const save = () => fs.writeFileSync(path.join(outDir,'results.json'), JSON.stringify(results, null, 1));
(async () => {
  const browser = await puppeteer.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: 'new', args: ['--no-sandbox','--lang=ar'] });
  await Promise.all(Object.entries(byUser).map(async ([user, list]) => {
    const ctx = await browser.createIncognitoBrowserContext();
    const page = await ctx.newPage();
    await page.setViewport({ width: 1440, height: 1000, deviceScaleFactor: 1.25 });
    if (user !== 'guest') { try { await page.goto(BASE + '/dev-login/' + user, { waitUntil: 'domcontentloaded', timeout: 90000 }); } catch (e) { console.log('login fail', user, e.message); } }
    for (const j of list) {
      const key = j.id + '__u' + user;
      try {
        const resp = await page.goto(BASE + j.url, { waitUntil: 'networkidle2', timeout: 90000 }).catch(async e => { return null; });
        if (j.follow) { const href = await page.evaluate(re => { const a=[...document.querySelectorAll("a[href]")].find(a=>new RegExp(re).test(new URL(a.href).pathname)); return a? a.href : null; }, j.follow); if (href) await page.goto(href,{waitUntil:"networkidle2",timeout:90000}).catch(()=>null); }
        await new Promise(r => setTimeout(r, 1200)); await page.evaluate(async()=>{ try{await document.fonts.ready}catch(e){} document.querySelectorAll("body *").forEach(e=>{const cs=getComputedStyle(e); if(cs.position==="fixed"){const r=e.getBoundingClientRect(); if(r.width<140&&r.height<140&&r.bottom>innerHeight-200) e.style.display="none";}}); window.scrollTo(0,0);});
        const status = resp ? resp.status() : 0;
        const info = await page.evaluate(() => {
          const t = s => [...document.querySelectorAll(s)].map(e => e.innerText.replace(/\s+/g,' ').trim()).filter(x => x && x.length < 140);
          const main = document.querySelector('main, .main-content, #content, .content-wrapper') || document.body;
          const q = s => [...main.querySelectorAll(s)].map(e => e.innerText.replace(/\s+/g,' ').trim()).filter(x => x && x.length < 140);
          return { url: location.pathname + location.search, title: document.title,
            h: q('h1,h2,h3,h4,h5,.card-title,.card-header'), th: [...new Set(q('th'))], btn: [...new Set(q('a.btn, button, .nav-link, .nav-tabs a'))].slice(0,60),
            labels: [...new Set(q('label'))].slice(0,60), rows: main.querySelectorAll('tbody tr').length, cards: main.querySelectorAll('.card').length,
            text: (main.innerText||'').replace(/\s+/g,' ').slice(0, 2500), height: document.documentElement.scrollHeight };
        });
        const h = Math.min(info.height, j.maxh || 1350);
        const file = key + '.jpg';
        await page.screenshot({ path: path.join(outDir, 'shots', file), type: 'jpeg', quality: 80, clip: { x: 0, y: (j.y||0), width: 1440, height: Math.min(h-(j.y||0), 1000) } });
        results[key] = { ...j, user, status, file, ...info };
        console.log(status, key, info.url, info.rows, info.cards);
      } catch (e) { console.log('ERR', key, e.message); results[key] = { ...j, user, error: e.message }; }
      save();
    }
    await ctx.close();
  }));
  await browser.close();
})();
