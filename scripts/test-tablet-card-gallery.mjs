import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:768,height:1024});
  await page.goto('http://127.0.0.1:8086/shop-2/',{waitUntil:'domcontentloaded'});
  const before=await page.$eval('.store-grid .product-card:first-child .product-image img',image=>image.src);
  await page.click('.store-grid .product-card:first-child .product-card-gallery button:last-child');
  const after=await page.$eval('.store-grid .product-card:first-child .product-image img',image=>image.src);
  if(before===after)throw new Error('Second gallery dot did not change the image');
  if(!(await page.$eval('.store-grid .product-card:first-child .product-card-gallery button:last-child',dot=>dot.getAttribute('aria-pressed')==='true')))throw new Error('Selected gallery dot state was not updated');
  await page.click('.store-grid .product-card:first-child .product-card-gallery button:first-child');
  if((await page.$eval('.store-grid .product-card:first-child .product-image img',image=>image.src))!==before)throw new Error('First gallery dot did not restore the image');
  const layout=await page.evaluate(()=>({columns:getComputedStyle(document.querySelector('.store-grid')).gridTemplateColumns.split(' ').length,footerY:Math.round(document.querySelector('footer').getBoundingClientRect().y+scrollY)}));
  if(layout.columns!==2||Math.abs(layout.footerY-3021)>30)throw new Error(`Tablet layout mismatch: ${JSON.stringify(layout)}`);
  console.log('Tablet card image dots and two-column layout: PASS');
}finally{await browser.close();}
