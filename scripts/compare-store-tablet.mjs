import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  for(const url of ['https://edaps.store/shop-2/','http://127.0.0.1:8086/shop-2/']){
    const page=await browser.newPage();await page.setViewport({width:768,height:1024});await page.goto(url,{waitUntil:'domcontentloaded',timeout:45000});await new Promise(resolve=>setTimeout(resolve,1200));
    const result=await page.evaluate(()=>{
      const rect=selector=>{const element=document.querySelector(selector);if(!element)return null;const r=element.getBoundingClientRect();return {x:Math.round(r.x),y:Math.round(r.y),width:Math.round(r.width),height:Math.round(r.height)}};
      return Object.fromEntries(['header','h1','.store-toolbar','.store-controls','.product-grid','.product-card','.product-image','.product-card-body','footer','.footer-main','.footer-bottom'].map(selector=>[selector,rect(selector)]));
    });console.log(url,JSON.stringify(result));await page.close();
  }
}finally{await browser.close();}
