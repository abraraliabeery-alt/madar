// re-encode every screenshot referenced by content.js into small/<run>/<file> at 1400px, quality 0.72
const puppeteer = require('C:/Users/Abrar/Desktop/A/aqar/node_modules/puppeteer-core');
const fs = require('fs'), path = require('path');
const D = __dirname;
const C = require('./content.js');
const files = [...new Set(C.parts.flatMap(p => p.sections.map(s => s.shot)))];
(async () => {
  const b = await puppeteer.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: 'new', args: ['--allow-file-access-from-files'] });
  const p = await b.newPage();
  await p.goto('file:///' + path.join(D, 'build.js').replace(/\\/g, '/'));
  for (const f of files) {
    const src = 'file:///' + path.join(D, f).replace(/\\/g, '/');
    const data = await p.evaluate(async (src) => {
      const im = new Image(); im.src = src; await im.decode();
      const w = 1400, h = Math.round(im.height * w / im.width);
      const c = document.createElement('canvas'); c.width = w; c.height = h;
      const x = c.getContext('2d'); x.imageSmoothingQuality = 'high'; x.drawImage(im, 0, 0, w, h);
      return c.toDataURL('image/jpeg', 0.72);
    }, src);
    const out = path.join(D, 'small', f);
    fs.mkdirSync(path.dirname(out), { recursive: true });
    fs.writeFileSync(out, Buffer.from(data.split(',')[1], 'base64'));
  }
  await b.close(); console.log('shrunk', files.length);
})();
