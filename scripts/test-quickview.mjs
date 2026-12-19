import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:process.env.EDAPS_BROWSER||'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/shop-2/',{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>{localStorage.setItem('edaps_cookie_notice','accepted');document.querySelector('[data-cookie-notice]').hidden=true;});
  const simple=await page.$('[data-quickview-url="/quickview/the-fresh-minimalism-tee/"]');
  await (await simple.evaluateHandle(element=>element.closest('.product-card'))).hover();await simple.click();
  await page.waitForFunction(()=>document.querySelector('.quickview-dialog')?.open,{timeout:10000});
  if(!(await page.$eval('.quickview-dialog .add-form',form=>form.action.endsWith('/cart/add/')&&!!form.querySelector('[name="_csrf"]'))))throw new Error('Quickview cart form is incomplete');
  await page.click('.quickview-dialog [data-quantity-step="1"]');
  if((await page.$eval('#quickview-quantity',element=>element.value))!=='2')throw new Error('Quickview quantity button failed');
  await page.click('[data-quickview-close]');
  if(await page.$eval('.quickview-dialog',element=>element.open))throw new Error('Preview did not close');
  const variable=await page.$('[data-quickview-url="/quickview/e-daps-tough-fashion-shorts/"]');
  await (await variable.evaluateHandle(element=>element.closest('.product-card'))).hover();await variable.click();
  await page.waitForFunction(()=>document.querySelector('.quickview-dialog')?.open,{timeout:10000});
  const optionCount=await page.$eval('.quickview-dialog [name="variation_id"]',select=>select.options.length);
  if(optionCount<2)throw new Error('Variable options missing from preview');
  const variation=await page.$eval('.quickview-dialog [name="variation_id"]',select=>[...select.options].find(option=>option.value&&!option.disabled)?.value);
  if(!variation)throw new Error('No available variation to test');
  await page.select('.quickview-dialog [name="variation_id"]',variation);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.click('.quickview-dialog .add-form [type="submit"]')]);
  if(!(await page.$('.cart-line')))throw new Error('Variable Quickview did not add a cart line');
  await page.goto('http://127.0.0.1:8086/shop-2/',{waitUntil:'domcontentloaded'});
  const simpleAgain=await page.$('[data-quickview-url="/quickview/the-fresh-minimalism-tee/"]');
  await (await simpleAgain.evaluateHandle(element=>element.closest('.product-card'))).hover();await simpleAgain.click();
  await page.waitForFunction(()=>document.querySelector('.quickview-dialog')?.open,{timeout:10000});
  await page.click('.quickview-dialog [data-quantity-step="1"]');
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.click('.quickview-dialog .add-form [type="submit"]')]);
  if(!new URL(page.url()).pathname.startsWith('/cart'))throw new Error('Quickview did not reach cart');
  const cartQuantity=await page.$eval('.cart-line:last-child [name="quantity"]',input=>input.value);
  if(cartQuantity!=='2')throw new Error(`Expected two items in cart, got ${cartQuantity}`);
  if((await page.$$('.cart-line')).length!==2)throw new Error('Expected both Quickview products in cart');
  console.log('Simple and variable Quickview, cart add, and quantity: PASS');
}finally{await browser.close();}
