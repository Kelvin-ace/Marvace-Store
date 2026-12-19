import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try {
  const page=await browser.newPage();await page.setViewport({width:390,height:844,isMobile:true,hasTouch:true});
  await page.goto((process.argv[2]??'https://edaps.store')+'/shop-2/',{waitUntil:'domcontentloaded',timeout:45000});
  await page.evaluate(()=>window.scrollTo(0,500));await new Promise(r=>setTimeout(r,1800));
  const result=await page.evaluate(()=>{
    const title=[...document.querySelectorAll('a')].find(a=>a.textContent?.trim()==='E Daps soft & breathable Shorts');
    const card=title?.closest('li,.rey-product,[class*="productItem"],[class*="productCard"]')??title?.parentElement?.parentElement;
    const style=e=>{if(!e)return null;const r=e.getBoundingClientRect(),c=getComputedStyle(e);return{tag:e.tagName,classes:e.className,x:Math.round(r.x),y:Math.round(r.y+scrollY),w:Math.round(r.width),h:Math.round(r.height),font:c.fontSize,family:c.fontFamily,weight:c.fontWeight,letterSpacing:c.letterSpacing,whiteSpace:c.whiteSpace,color:c.color,display:c.display,margin:c.margin,padding:c.padding,aspect:c.aspectRatio}};
    const cards=[...document.querySelectorAll('li.product,.store-grid .product-card')];
    return{title:style(title),card:style(card),thumbnail:style(card?.querySelector('.rey-productThumbnail,.product-image')),image:style(card?.querySelector('img')),price:style(card?.querySelector('.price')),cards:cards.map(e=>({y:Math.round(e.getBoundingClientRect().top+scrollY),h:Math.round(e.getBoundingClientRect().height)})),footer:style(document.querySelector('footer')),footerLinks:[...document.querySelectorAll('footer a[href]')].filter(a=>/^https?:/.test(a.href)).map(a=>({href:a.href,label:a.getAttribute('aria-label')??a.textContent.trim(),title:a.title})).slice(0,30),children:[...card?.children??[]].map(style)};
  });console.log(JSON.stringify(result,null,2));
} finally {await browser.close();}
