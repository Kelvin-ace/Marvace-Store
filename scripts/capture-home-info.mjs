import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/',{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>{localStorage.setItem('edaps_cookie_notice','accepted');document.querySelector('[data-cookie-notice]').hidden=true;});
  await page.$eval('.home-info',element=>element.scrollIntoView());
  await page.waitForFunction(()=>[...document.querySelectorAll('.home-info img')].every(image=>image.complete&&image.naturalWidth>0),{timeout:15000});
  await (await page.$('.home-info')).screenshot({path:'storage/audit/local/home-info-desktop.png'});
  const loaded=await page.$$eval('.home-info img',images=>images.map(image=>({complete:image.complete,width:image.naturalWidth})));
  if(loaded.some(image=>!image.complete||!image.width))throw new Error('Service icon did not load');
  console.log('Home service strip media: PASS');
}finally{await browser.close();}
