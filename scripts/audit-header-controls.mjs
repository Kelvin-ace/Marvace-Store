import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto(process.argv[2]||'https://edaps.store/',{waitUntil:'domcontentloaded',timeout:45000});
  await new Promise(resolve=>setTimeout(resolve,4500));
  const controls=await page.evaluate(()=>[...document.querySelectorAll('header a,header button,[class*="Header"] a,[class*="Header"] button')].filter(e=>/account|search/i.test([e.textContent,e.getAttribute('aria-label'),e.className].join(' '))).slice(0,20).map(e=>({tag:e.tagName,text:e.textContent.trim().slice(0,50),label:e.getAttribute('aria-label'),href:e.getAttribute('href'),class:e.className,visible:!!e.getClientRects().length})));
  console.log(JSON.stringify({url:page.url(),controls},null,2));
  for(const [name,selector] of [['account','.js-rey-headerAccount'],['search','.js-rey-headerSearch-toggle']]){
    await page.click(selector);await new Promise(resolve=>setTimeout(resolve,1200));
    const state=await page.evaluate(()=>({url:location.href,visibleLayers:[...document.querySelectorAll('[class*="account"],[class*="Account"],[class*="search"],[class*="Search"]')].filter(e=>{const r=e.getBoundingClientRect(),s=getComputedStyle(e);return r.width>100&&r.height>100&&s.visibility!=='hidden'&&s.display!=='none'&&r.left<innerWidth&&r.right>0}).slice(-12).map(e=>({class:typeof e.className==='string'?e.className.slice(0,140):'',text:e.textContent.trim().slice(0,220),rect:{x:Math.round(e.getBoundingClientRect().x),y:Math.round(e.getBoundingClientRect().y),w:Math.round(e.getBoundingClientRect().width),h:Math.round(e.getBoundingClientRect().height)}}))}));
    console.log(JSON.stringify({name,...state},null,2));
    await page.screenshot({path:`storage/audit/live/${name}-open-desktop.png`});
    await page.keyboard.press('Escape');
  }
}finally{await browser.close();}
