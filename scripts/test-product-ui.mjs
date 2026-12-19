import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();
  await page.setViewport({width:390,height:844,deviceScaleFactor:1,hasTouch:true,isMobile:true});
  await page.goto('http://127.0.0.1:8086/product/the-fresh-minimalism-tee/',{waitUntil:'domcontentloaded'});
  const qty=()=>page.$eval('#quantity',input=>Number(input.value));
  if(await qty()!==1)throw new Error('Initial quantity is incorrect');
  await page.click('[data-quantity-step="1"]');
  if(await qty()!==2)throw new Error('Increase button failed');
  await page.click('[data-quantity-step="-1"]');
  await page.click('[data-quantity-step="-1"]');
  if(await qty()!==1)throw new Error('Minimum quantity was not enforced');
  const before=await page.$eval('.main-product-image',image=>image.src);
  await page.$eval('.main-product-image',image=>{
    image.dispatchEvent(new TouchEvent('touchstart',{changedTouches:[new Touch({identifier:1,target:image,clientX:300,clientY:300})]}));
    image.dispatchEvent(new TouchEvent('touchend',{changedTouches:[new Touch({identifier:1,target:image,clientX:100,clientY:300})]}));
  });
  const after=await page.$eval('.main-product-image',image=>image.src);
  if(before===after)throw new Error('Gallery swipe did not change image');
  const progress=await page.$eval('.gallery-progress',element=>({now:element.getAttribute('aria-valuenow'),max:element.getAttribute('aria-valuemax')}));
  if(progress.now!=='2'||Number(progress.max)<2)throw new Error('Gallery progress did not update');
  console.log('Product quantity and gallery UI: PASS');
}finally{await browser.close();}
