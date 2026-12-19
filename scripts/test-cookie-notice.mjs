import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();
  await page.goto('http://127.0.0.1:8086/shop-2/',{waitUntil:'domcontentloaded'});
  if(await page.$eval('[data-cookie-notice]',element=>element.hidden))throw new Error('Notice hidden before acceptance');
  await page.click('[data-cookie-accept]');
  if(!(await page.$eval('[data-cookie-notice]',element=>element.hidden)))throw new Error('Notice did not close');
  await page.reload({waitUntil:'domcontentloaded'});
  if(!(await page.$eval('[data-cookie-notice]',element=>element.hidden)))throw new Error('Consent did not persist');
  console.log('Cookie notice persistence: PASS');
}finally{await browser.close();}
