import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
import {mkdir} from 'node:fs/promises';

const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try {
  const page=await browser.newPage();
  await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/product/the-fresh-minimalism-tee/',{waitUntil:'domcontentloaded',timeout:45000});
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:30000}),page.click('.add-form button[type="submit"]')]);
  console.log('After add:',page.url());
  await page.goto('http://127.0.0.1:8086/checkout/',{waitUntil:'domcontentloaded',timeout:45000});
  await new Promise(r=>setTimeout(r,1000));
  await mkdir('storage/audit/local',{recursive:true});
  await page.screenshot({path:'storage/audit/local/checkout-populated-desktop.png',fullPage:true});
  const info=await page.evaluate(()=>({title:document.title,form:!!document.querySelector('.checkout-form'),country:document.querySelector('[data-billing-country]')?.value,shipping:document.querySelector('[data-shipping-rate]')?.textContent,total:document.querySelector('[data-order-total]')?.textContent,disabled:document.querySelector('.checkout-payment button')?.disabled}));
  if(info.shipping!=='Free shipping: R0.00' || info.total!=='R699.99' || !info.disabled)throw new Error(`Initial checkout quote mismatch: ${JSON.stringify(info)}`);
  await page.select('[data-billing-country]','US');
  await page.waitForFunction(()=>document.querySelector('[data-order-total]')?.textContent==='R709.99');
  await page.click('[data-shipping-toggle]');
  await page.waitForFunction(()=>!document.querySelector('[data-shipping-fields]').hidden);
  await page.select('[data-shipping-country]','ZA');
  await page.waitForFunction(()=>document.querySelector('[data-order-total]')?.textContent==='R699.99');
  await page.click('[data-shipping-toggle]');
  await page.select('[data-billing-country]','NG');
  await page.waitForFunction(()=>document.querySelector('[data-order-total]')?.textContent==='R709.99');
  await page.screenshot({path:'storage/audit/local/checkout-nigeria-desktop.png',fullPage:true});
  console.log(JSON.stringify(info));
} finally {await browser.close();}
