import puppeteer from 'puppeteer';

const base = 'http://127.0.0.1:8000';
const args = process.argv.slice(2);
const mobile = args.includes('--mobile');
const rawPath = (args.find(a => a.startsWith('p=')) || 'p=/facility').slice(2);

const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage();
await page.setViewport(mobile ? { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true } : { width: 1440, height: 900, deviceScaleFactor: 1.5 });

await page.goto(`${base}/dev-login/2`, { waitUntil: 'networkidle2', timeout: 40000 });
await page.goto(`${base}${rawPath}`, { waitUntil: 'networkidle2', timeout: 40000 });
await new Promise(r => setTimeout(r, 1500));

const tag = rawPath.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'home';
const out = `shot-${tag}${mobile ? '-mobile' : ''}.png`;
await page.screenshot({ path: out, fullPage: true });
console.log('saved', out, '|', await page.title(), '|', page.url());
await browser.close();
