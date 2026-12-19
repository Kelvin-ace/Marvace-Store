import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto(process.argv[2]||'https://edaps.store/',{waitUntil:'domcontentloaded',timeout:45000});
  await new Promise(resolve=>setTimeout(resolve,2500));
  const data=await page.evaluate(()=>[...document.querySelectorAll('img,div,section')].map(element=>{
    const rect=element.getBoundingClientRect();
    const style=getComputedStyle(element);
    const source=element.tagName==='IMG'?element.currentSrc:style.backgroundImage;
    if(!source||source==='none'||rect.width<600||rect.height<400||rect.y>900||rect.bottom<0)return null;
    return {tag:element.tagName,className:String(element.className).slice(0,130),source:source.startsWith('data:')?'lazy placeholder':source.slice(0,260),dataSrc:element.getAttribute('data-src'),dataSrcset:element.getAttribute('data-srcset')?.slice(0,200),x:Math.round(rect.x),y:Math.round(rect.y),width:Math.round(rect.width),height:Math.round(rect.height),size:style.backgroundSize,position:style.backgroundPosition,fit:style.objectFit};
  }).filter(Boolean).slice(0,30));
  console.log(JSON.stringify(data,null,2));
}finally{await browser.close();}
