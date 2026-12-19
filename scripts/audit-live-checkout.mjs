import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
import {mkdir,writeFile} from 'node:fs/promises';

const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try {
  const page=await browser.newPage();
  await page.setViewport({width:1440,height:900});
  await page.goto('https://edaps.store/product/the-fresh-minimalism-tee/',{waitUntil:'domcontentloaded',timeout:60000});
  const add=await page.evaluate(()=>{
    const form=document.querySelector('form.cart');
    return form?{action:form.action,buttons:[...form.querySelectorAll('button')].map(x=>x.textContent.trim())}:null;
  });
  if(!add)throw new Error('Product add-to-cart form missing');
  await page.evaluate(()=>{const form=document.querySelector('form.cart');form.querySelector('button[type="submit"],button.single_add_to_cart_button')?.click();});
  await new Promise(r=>setTimeout(r,2500));
  await page.goto('https://edaps.store/checkout/',{waitUntil:'domcontentloaded',timeout:60000});
  await new Promise(r=>setTimeout(r,1800));
  const audit=await page.evaluate(()=>({url:location.href,title:document.title,headings:[...document.querySelectorAll('h1,h2,h3')].map(x=>x.textContent.trim()).slice(0,30),fields:[...document.querySelectorAll('form.checkout input,form.checkout select,form.checkout textarea')].map(x=>({name:x.name,type:x.type,required:x.required,label:x.closest('p')?.querySelector('label')?.textContent.trim().slice(0,90)})),paymentText:document.querySelector('#payment')?.innerText.slice(0,1000),bodyText:document.body.innerText.slice(0,4000)}));
  await mkdir('storage/audit/live',{recursive:true});
  await page.screenshot({path:'storage/audit/live/checkout-populated-desktop.png',fullPage:true});
  await writeFile('storage/audit/live/checkout-populated.json',JSON.stringify(audit,null,2));
  console.log(JSON.stringify({add,url:audit.url,headings:audit.headings,fields:audit.fields,paymentText:audit.paymentText},null,2));
} finally {await browser.close();}
