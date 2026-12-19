import puppeteer from '../.audit-tools/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';

const browser=await puppeteer.launch({executablePath:'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',headless:true,args:['--no-sandbox']});
try {
  const page=await browser.newPage();
  await page.setViewport({width:1440,height:900});
  await page.goto('http://127.0.0.1:8086/',{waitUntil:'domcontentloaded'});
  const state=()=>page.evaluate(()=>({active:[...document.querySelectorAll('.hero-panel')].findIndex(x=>x.classList.contains('is-active')),count:document.querySelectorAll('.hero-panel').length,position:document.querySelector('[data-hero-position]')?.textContent,scrollY,trackHeight:document.querySelector('[data-hero-track]').offsetHeight}));
  const first=await state();
  if(first.active!==0 || first.count!==6)throw new Error(`Initial hero mismatch: ${JSON.stringify(first)}`);
  await page.evaluate(()=>{for(let i=0;i<3;i++)window.dispatchEvent(new WheelEvent('wheel',{deltaY:60,cancelable:true}));});
  const firstSwipe=await state();
  if(firstSwipe.active!==1)throw new Error(`One wheel gesture skipped a slide: ${JSON.stringify(firstSwipe)}`);
  // A trackpad's tiny momentum events should not block the next real swipe.
  await page.evaluate(async()=>{
    for(let i=0;i<8;i++){
      await new Promise(r=>setTimeout(r,28));
      window.dispatchEvent(new WheelEvent('wheel',{deltaY:2,cancelable:true}));
    }
  });
  await page.mouse.move(1240,380);
  await page.mouse.wheel({deltaY:180});
  const nextSwipe=await state();
  if(nextSwipe.active!==2)throw new Error(`Next wheel gesture was blocked by momentum: ${JSON.stringify(nextSwipe)}`);
  const pointerPositions=[[180,320],[720,450],[1290,350],[380,620],[1050,290],[90,480]];
  for(const [index,expected] of [3,4,5,4,3,2,1,0].entries()){
    await new Promise(r=>setTimeout(r,320));
    await page.mouse.move(...pointerPositions[index%pointerPositions.length]);
    await page.mouse.wheel({deltaY:expected>Number((await state()).active)?180:-180});
    const actual=await state();
    if(actual.active!==expected)throw new Error(`Wheel gesture missed adjacent slide ${expected}: ${JSON.stringify(actual)}`);
  }
  await page.hover('.hero-cover-showcase');
  const hoverAnimation=await page.$eval('.hero-cover-image.is-current',image=>getComputedStyle(image).animationName);
  if(hoverAnimation!=='none')throw new Error(`Cover image still animates on hover: ${hoverAnimation}`);
  await page.click('[data-hero-next]');
  const second=await state();
  if(second.active!==1 || second.position!=='2 / 6')throw new Error(`Next hero mismatch: ${JSON.stringify(second)}`);
  await page.evaluate(()=>window.scrollTo(0,document.querySelector('[data-hero-track]').offsetHeight));
  await new Promise(r=>setTimeout(r,300));
  const last=await state();
  if(last.active!==5)throw new Error(`Scroll hero mismatch: ${JSON.stringify(last)}`);
  console.log('PASS: source hero imagery, controls, and scroll transitions');
} finally { await browser.close(); }
