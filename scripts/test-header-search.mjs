import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/about-us/',{waitUntil:'domcontentloaded'});
  await page.click('.search-link');
  if(!(await page.$eval('.header-search-dialog',dialog=>dialog.open)))throw new Error('Search overlay did not open');
  await page.type('#header-search-input','minimalism');
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.click('.header-search-dialog [type="submit"]')]);
  if(!new URL(page.url()).searchParams.has('s'))throw new Error('Search query was not submitted');
  if(!(await page.$eval('.search-form',form=>form.classList.contains('is-open'))))throw new Error('Store search form did not show query');
  if(!(await page.$('.store-grid .product-card')))throw new Error('Search returned no product card');
  console.log('Header search overlay and product results: PASS');
}finally{await browser.close();}
