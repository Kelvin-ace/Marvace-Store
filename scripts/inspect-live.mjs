import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try {
 const page=await browser.newPage();await page.goto(process.argv[2]||'https://edaps.store/',{waitUntil:'domcontentloaded',timeout:45000});
 const result=await page.evaluate(()=>{
  const footer=document.querySelector('footer');if(!footer)return {};
  return {images:[...footer.querySelectorAll('img')].map(x=>({src:x.getAttribute('data-src')||x.src,alt:x.alt})),backgrounds:[footer,...footer.querySelectorAll('*')].map(x=>({name:x.className?.toString().slice(0,100),bg:getComputedStyle(x).backgroundImage})).filter(x=>x.bg&&x.bg!=='none').slice(0,20),links:[...footer.querySelectorAll('a[href]')].map(x=>({text:x.textContent.trim().slice(0,40),href:x.href})).filter(x=>x.href&&!x.href.startsWith(location.origin)).slice(0,20)};
 });console.log(JSON.stringify(result,null,2));
}finally{await browser.close();}
