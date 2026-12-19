import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';

const chrome = process.env.EDAPS_BROWSER || 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const root = process.argv[2] || 'https://edaps.store';
const allRoutes = {
  home: '/', store: '/shop-2/', product: '/product/the-fresh-minimalism-tee/',
  cart: '/cart/', checkout: '/checkout/', account: '/my-account/',
  content: '/about-us/', contact: '/contact-us/', blog: '/blog/',
  article: '/a-lesson-in-pant-silhouettes-with-our-design-team/',
};
const viewports = { desktop: [1440, 900], tablet: [768, 1024], mobile: [390, 844] };
const selected = process.argv[3] ? new Set(process.argv[3].split(',')) : null;
const routes = Object.fromEntries(Object.entries(allRoutes).filter(([name]) => !selected || selected.has(name)));
const out = path.resolve(root.includes('edaps.store') ? 'storage/audit/live' : 'storage/audit/local');
await mkdir(out, { recursive: true });
const browser = await puppeteer.launch({ executablePath: chrome, headless: true, args: ['--no-sandbox'] });
const records = [];
try {
  for (const [name, route] of Object.entries(routes)) {
    for (const [device, [width, height]] of Object.entries(viewports).filter(([device]) => !process.argv[4] || process.argv[4].split(',').includes(device))) {
      const page = await browser.newPage();
      await page.setViewport({ width, height, deviceScaleFactor: 1, isMobile: device === 'mobile', hasTouch: device !== 'desktop' });
      let response;
      let error = null;
      try {
        response = await page.goto(root + route, { waitUntil: 'domcontentloaded', timeout: 45000 });
        await Promise.race([page.evaluate(() => document.fonts.ready), new Promise(resolve => setTimeout(resolve, 4000))]);
        await new Promise(resolve => setTimeout(resolve, 1100));
        const pageHeight = await page.evaluate(() => document.documentElement.scrollHeight);
        for (let y = 0; y < pageHeight; y += height * 0.75) {
          await page.evaluate(scrollY => window.scrollTo(0, scrollY), y);
          await new Promise(resolve => setTimeout(resolve, 180));
        }
        await page.evaluate(() => window.scrollTo(0, 0));
        await new Promise(resolve => setTimeout(resolve, 700));
      } catch (e) { error = e.message; }
      const data = await page.evaluate(() => {
        const css = (selector) => {
          const el = document.querySelector(selector);
          if (!el) return null;
          const s = getComputedStyle(el);
          const r = el.getBoundingClientRect();
          return { selector, text: el.textContent?.trim().slice(0, 100), x: Math.round(r.x), y: Math.round(r.y), width: Math.round(r.width), height: Math.round(r.height), fontFamily: s.fontFamily, fontSize: s.fontSize, fontWeight: s.fontWeight, lineHeight: s.lineHeight, color: s.color, background: s.backgroundColor, padding: s.padding, margin: s.margin, gap: s.gap, display: s.display, position: s.position };
        };
        return {
          title: document.title, headings: [...document.querySelectorAll('h1,h2,h3')].slice(0, 25).map(e => e.textContent.trim()),
          links: [...document.querySelectorAll('a[href]')].map(a => ({ text: a.textContent.trim().slice(0, 80), href: a.href })).filter(x => x.text),
          forms: [...document.querySelectorAll('form')].map(f => ({ action: f.action, method: f.method, inputs: [...f.querySelectorAll('input,select,textarea')].map(e => ({ name: e.name, type: e.type })) })),
          styles: ['body','header','.rey-siteHeader','.rey-siteHeader__wrapper','h1','h2','.woocommerce','.rey-productGrid','footer','button','.button'].map(css).filter(Boolean),
          pageWidth: document.documentElement.scrollWidth, pageHeight: document.documentElement.scrollHeight,
        };
      }).catch(() => ({}));
      const shot = path.join(out, `${name}-${device}.png`);
      try { await page.screenshot({ path: shot, fullPage: true }); } catch (e) { error = error || e.message; }
      records.push({ name, route, device, status: response?.status() ?? null, finalUrl: page.url(), error, ...data });
      console.log(`${name} ${device}: ${response?.status() ?? '?'} ${error ?? ''}`);
      await page.close();
    }
  }
} finally {
  await browser.close();
  await writeFile(path.join(out, 'audit.json'), JSON.stringify(records, null, 2));
}
