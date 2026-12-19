import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const base='http://127.0.0.1:8086';
const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();
  await page.setViewport({width:1280,height:800});
  await page.goto(base+'/',{waitUntil:'networkidle2'});
  const desktop=await page.evaluate(()=>({
    greeting:document.querySelector('.holiday-bar')?.innerText,
    slides:[...document.querySelectorAll('.hero-panel')].map((panel,index)=>({
      index,title:panel.querySelector('h2')?.textContent,
      link:panel.querySelector('.hero-promo-copy>a')?.getAttribute('href'),
      image:panel.querySelector('.hero-desktop-art img')?.getAttribute('src'),
      imageFit:panel.querySelector('.hero-desktop-art img')?getComputedStyle(panel.querySelector('.hero-desktop-art img')).objectFit:null,
      copyBackground:getComputedStyle(panel.querySelector('.hero-promo-copy')).backgroundColor,
    })),
  }));
  if(desktop.slides.length!==6)throw new Error('Expected six slides');
  await page.setViewport({width:1295,height:605});
  const framing=await page.evaluate(()=>([...document.querySelectorAll('.hero-panel.hero-promo')].map(panel=>{
    const stage=panel.querySelector('.hero-desktop-art').getBoundingClientRect();
    const image=panel.querySelector('.hero-desktop-art img').getBoundingClientRect();
    const copy=getComputedStyle(panel.querySelector('.hero-promo-copy'));
    const art=getComputedStyle(panel.querySelector('.hero-desktop-art'));
    return {title:panel.querySelector('h2')?.textContent,clearance:{top:image.top-stage.top,bottom:stage.bottom-image.bottom,left:image.left-stage.left,right:stage.right-image.right},copy:copy.backgroundColor,copyColor:copy.color,art:art.backgroundImage,artColor:art.backgroundColor};
  })));
  if(framing.some(slide=>Object.values(slide.clearance).some(value=>value<20)))throw new Error('Product framing is clipped '+JSON.stringify(framing));
  if(framing[4].copy!=='rgb(18, 18, 18)'||framing[4].copyColor!=='rgb(255, 246, 245)'||framing[4].art!=='none'||framing[4].artColor!=='rgb(255, 212, 0)')throw new Error('Graphic tee colors incorrect '+JSON.stringify(framing[4]));
  if(framing[2].copy!=='rgb(255, 212, 0)'||framing[2].title?.trim().toUpperCase()!=='SHADOW MOTION')throw new Error('Hoodie slide order or yellow incorrect '+JSON.stringify(framing[2]));
  if(framing[3].title?.trim().toUpperCase()!=='IVORY STANDARD')throw new Error('Polo slide order incorrect '+JSON.stringify(framing[3]));
  await page.evaluate(()=>document.querySelector('[data-hero-target="5"]').click());
  await new Promise(resolve=>setTimeout(resolve,650));
  await page.hover('.hero-side-social a:first-child');
  await new Promise(resolve=>setTimeout(resolve,250));
  const socialHover=await page.$eval('.hero-side-social a:first-child',node=>getComputedStyle(node).color);
  if(socialHover!=='rgb(231, 1, 4)')throw new Error('Hero social hover color incorrect '+socialHover);
  if(process.argv.includes('--screenshots'))await page.screenshot({path:'tests/campaign-graphic-desktop.png'});
  await page.setViewport({width:1280,height:800});
  if(!desktop.greeting?.includes('Merry Christmas')||!desktop.greeting.includes('Happy New Year'))throw new Error('Missing holiday greeting');
  const expected=['crimson-reign-varsity-jacket','midnight-armor-puffer-jacket','shadow-motion-graphic-hoodie','ivory-standard-polo','graffiti-spirit-tee'];
  for(let i=0;i<expected.length;i++){
    const slide=desktop.slides[i+1];
    if(slide.link!==`/product/${expected[i]}/`||slide.imageFit!=='contain')throw new Error('Incorrect slide '+JSON.stringify(slide));
    const response=await page.goto(base+slide.link,{waitUntil:'domcontentloaded'});
    if(response.status()!==200||!await page.$('.product-page'))throw new Error('Product page failed '+slide.link);
    const comingSoon=await page.$eval('.product-price',node=>node.textContent.includes('Price coming soon'));
    if(!comingSoon)throw new Error('Unpriced item does not show coming soon '+slide.link);
    if(await page.$('.add-form'))throw new Error('Unpriced item still offers add to cart '+slide.link);
  }
  await page.goto(base+'/',{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>document.querySelector('[data-hero-target="1"]').click());
  await page.waitForFunction(()=>document.querySelector('.hero-panel:nth-child(2) .hero-desktop-art img').naturalWidth>0);
  await new Promise(resolve=>setTimeout(resolve,650));
  await page.evaluate(()=>document.querySelector('[data-hero-target="3"]').click());
  await page.waitForFunction(()=>document.querySelector('.hero-panel:nth-child(4) .hero-desktop-art img').naturalWidth>0);
  await new Promise(resolve=>setTimeout(resolve,650));
  await page.setViewport({width:375,height:667});
  await page.reload({waitUntil:'domcontentloaded'});
  await page.evaluate(()=>window.scrollTo(0,0));
  const mobile=await page.evaluate(()=>({header:document.querySelector('.site-header').getBoundingClientRect().height,rootWidth:document.documentElement.scrollWidth,viewport:innerWidth,images:[...document.querySelectorAll('.hero-panel.hero-promo .hero-mobile-image')].map(image=>getComputedStyle(image).objectFit)}));
  if(mobile.rootWidth>mobile.viewport||mobile.images.some(fit=>fit!=='contain'))throw new Error('Mobile framing failed '+JSON.stringify(mobile));
  const graphicMobile=await page.evaluate(()=>({copy:getComputedStyle(document.querySelector('.hero-panel:nth-child(6) .hero-promo-copy')).color,art:getComputedStyle(document.querySelector('.hero-panel:nth-child(6) .hero-mobile-image')).backgroundImage,artColor:getComputedStyle(document.querySelector('.hero-panel:nth-child(6) .hero-mobile-image')).backgroundColor}));
  if(graphicMobile.copy!=='rgb(255, 246, 245)'||graphicMobile.art!=='none'||graphicMobile.artColor!=='rgb(255, 212, 0)')throw new Error('Mobile graphic colors incorrect '+JSON.stringify(graphicMobile));
  await page.evaluate(()=>document.querySelector('.hero-panel:nth-child(4)').scrollIntoView());
  await page.waitForFunction(()=>document.querySelector('.hero-panel:nth-child(4) .hero-mobile-image').naturalWidth>0);
  await page.evaluate(()=>document.querySelector('.hero-panel:nth-child(4) .hero-mobile-image').decode());
  console.log(`PASS: ${desktop.slides.length} campaign slides, product pages, holiday header, mobile fit`);
}finally{await browser.close()}
