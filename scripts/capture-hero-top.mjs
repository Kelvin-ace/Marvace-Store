import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/',{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>{localStorage.setItem('edaps_cookie_notice','accepted');document.querySelector('[data-cookie-notice]').hidden=true;});
  await new Promise(resolve=>setTimeout(resolve,1200));
  await page.screenshot({path:'storage/audit/local/home-desktop-first-viewport.png'});
  console.log(JSON.stringify(await page.evaluate(()=>[...document.querySelectorAll('.hero-panel')].map(element=>({className:element.className,opacity:getComputedStyle(element).opacity,visibility:getComputedStyle(element).visibility,backgroundSize:getComputedStyle(element).backgroundSize}))),null,2));
  await page.evaluate(()=>window.scrollTo(0,document.querySelector('.home-hero-track').offsetHeight));
  await new Promise(resolve=>setTimeout(resolve,700));
  await page.evaluate(()=>window.scrollTo(0,0));
  await new Promise(resolve=>setTimeout(resolve,1200));
  await page.screenshot({path:'storage/audit/local/home-desktop-return-top.png'});
  console.log('return',JSON.stringify(await page.evaluate(()=>({position:document.querySelector('[data-hero-position]').textContent,active:[...document.querySelectorAll('.hero-panel')].map(element=>({className:element.className,opacity:getComputedStyle(element).opacity,background:getComputedStyle(element).backgroundImage.slice(0,100)}))})),null,2));
}finally{await browser.close();}
