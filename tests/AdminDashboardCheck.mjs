import {execFileSync} from 'node:child_process';
import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const html=execFileSync('php',['tests/AdminDashboardRender.php'],{encoding:'utf8'}).replace('<head>','<head><base href="http://127.0.0.1:8086/">');
const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try{
  const page=await browser.newPage();
  await page.setViewport({width:1440,height:900});
  await page.setContent(html,{waitUntil:'load',timeout:60000});
  const desktop=await page.evaluate(()=>({sidebar:document.querySelector('.admin-sidebar').getBoundingClientRect().toJSON(),cards:document.querySelectorAll('.admin-overview-grid>.admin-card').length,links:[...document.querySelectorAll('.admin-sidebar a,.admin-nav-popover a')].map(a=>a.getAttribute('href')),chart:document.querySelector('.admin-chart')!==null,products:document.querySelectorAll('.admin-products-card tbody tr').length}));
  for(const href of ['/admin/products/','/admin/orders/','/admin/customers/','/admin/content/','/admin/settings/home/','/admin/settings/social/','/admin/settings/contact/'])if(!desktop.links.includes(href))throw new Error('Missing sidebar link '+href);
  if(desktop.cards!==4||!desktop.chart||!desktop.products)throw new Error('Dashboard composition failed '+JSON.stringify(desktop));
  if(process.argv.includes('--screenshots'))await page.screenshot({path:'tests/admin-dashboard-desktop.png'});
  await page.setViewport({width:390,height:844});
  const mobile=await page.evaluate(()=>({rootWidth:document.documentElement.scrollWidth,viewport:innerWidth,sidebar:document.querySelector('.admin-sidebar').getBoundingClientRect().toJSON(),cards:[...document.querySelectorAll('.admin-card')].map(card=>card.getBoundingClientRect().width)}));
  if(mobile.rootWidth>mobile.viewport||mobile.cards.some(width=>width>mobile.viewport))throw new Error('Mobile dashboard overflow '+JSON.stringify(mobile));
  if(process.argv.includes('--screenshots'))await page.screenshot({path:'tests/admin-dashboard-mobile.png'});
  console.log('PASS: admin dashboard cards, data, sidebar links, and mobile layout');
}finally{await browser.close()}
