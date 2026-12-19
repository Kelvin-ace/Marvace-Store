import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const b=await puppeteer.launch({executablePath:'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try {
 const p=await b.newPage();await p.setViewport({width:390,height:844,deviceScaleFactor:1});
 await p.goto('https://edaps.store/',{waitUntil:'networkidle2',timeout:60000});
 await new Promise(r=>setTimeout(r,3000));
 const result=await p.evaluate(()=>({
   hero:[...document.querySelectorAll('.rey-coverSplit img')].map(e=>({class:e.className,src:e.getAttribute('src'),display:getComputedStyle(e).display,rect:e.getBoundingClientRect().toJSON()})),
   sections:[...document.querySelectorAll('.rey-coverSplit-wrapper,.rey-coverSplit,.cSplit-slide,.elementor-top-section,.e-con-top')].slice(0,25).map(e=>({class:e.className,rect:e.getBoundingClientRect().toJSON(),text:e.innerText?.slice(0,100)})),
   cat:[...document.querySelectorAll('video')].slice(0,3).map(e=>({src:e.getAttribute('src'),rect:e.getBoundingClientRect().toJSON()}))
   ,links:[...document.querySelectorAll('.rey-coverSplit .cSplit-slide a')].map(e=>({text:e.innerText,href:e.href}))
   ,cards:[...document.querySelectorAll('.rey-coverSplit .cSplit-slide')].map(e=>({slide:e.getBoundingClientRect().toJSON(),children:[...e.children].map(c=>({class:c.className,rect:c.getBoundingClientRect().toJSON()}))}))
 }));console.log(JSON.stringify(process.argv.includes('--cards')?result.cards:result,null,2));
} finally {await b.close()}
