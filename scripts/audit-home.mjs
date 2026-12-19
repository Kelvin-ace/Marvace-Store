import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
import {mkdir} from 'node:fs/promises';
const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try {
 const page=await browser.newPage();await page.setViewport({width:390,height:844,deviceScaleFactor:1});
 const route=process.argv[2]||'/';
 console.log('Opening local page');
 await page.goto('http://127.0.0.1:8086'+route,{waitUntil:'domcontentloaded',timeout:20000});
 await new Promise(r=>setTimeout(r,1500));
 if(route==='/' && !process.argv.includes('--viewport')) {
  const height=await page.evaluate(()=>document.documentElement.scrollHeight);
  for(let y=0;y<height;y+=600) {await page.evaluate(y=>scrollTo(0,y),y);await new Promise(r=>setTimeout(r,80));}
  await page.evaluate(()=>scrollTo(0,0));
  await new Promise(r=>setTimeout(r,800));
 }
 console.log('Capturing page');
 await mkdir('storage/audit/local',{recursive:true});
 await page.screenshot({path:route==='/'?'storage/audit/local/home-mobile-v2.png':'storage/audit/local/product-mobile-v2.png',fullPage:!process.argv.includes('--viewport')});
 console.log(JSON.stringify(await page.evaluate(()=>({height:document.documentElement.scrollHeight,sections:[...document.querySelectorAll('.home-hero-track,.hero-panel,.home-categories,.home-products')].map(e=>({class:e.className,y:e.getBoundingClientRect().y+scrollY,height:e.getBoundingClientRect().height})),cards:[...document.querySelectorAll('.hero-promo-copy')].map(e=>({y:e.getBoundingClientRect().y+scrollY,height:e.getBoundingClientRect().height})),broken:[...document.images].filter(e=>!e.complete||!e.naturalWidth).map(e=>e.src)})),null,2));
}finally{await browser.close()}
