import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const url=process.argv[2]||'http://127.0.0.1:8086/product/the-fresh-minimalism-tee/';
const selectors=(process.argv[3]||'.site-header,.page-main,.product-gallery,.main-product-image,.product-detail,.category-label,.product-detail h1,.product-price,.description,.product-reviews,.site-footer').split(',');
const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try {const page=await browser.newPage();await page.setViewport({width:390,height:844,deviceScaleFactor:1});await page.goto(url,{waitUntil:'domcontentloaded',timeout:30000});await new Promise(r=>setTimeout(r,1500));
console.log(JSON.stringify(await page.evaluate(selectors=>selectors.map(selector=>{const element=document.querySelector(selector);if(!element)return {selector};const rect=element.getBoundingClientRect();const style=getComputedStyle(element);return {selector,y:rect.y+scrollY,height:rect.height,width:rect.width,font:style.fontSize,margin:style.margin,padding:style.padding}}),selectors),null,2));}
finally{await browser.close()}
