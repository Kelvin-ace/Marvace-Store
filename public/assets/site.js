const menuButton=document.querySelector('.menu-button');
const mobileMenu=document.querySelector('#mobile-menu');
if(menuButton&&mobileMenu){menuButton.addEventListener('click',()=>{const open=menuButton.getAttribute('aria-expanded')==='true';menuButton.setAttribute('aria-expanded',String(!open));mobileMenu.hidden=open;});}
const cookieNotice=document.querySelector('[data-cookie-notice]');
if(cookieNotice){let accepted=false;try{accepted=localStorage.getItem('marvace_cookie_notice')==='accepted';}catch{}cookieNotice.hidden=accepted;cookieNotice.querySelector('[data-cookie-accept]')?.addEventListener('click',()=>{try{localStorage.setItem('marvace_cookie_notice','accepted');}catch{}cookieNotice.hidden=true;});}
const searchDialog=document.querySelector('.header-search-dialog');
if(searchDialog){document.querySelector('.search-link')?.addEventListener('click',event=>{event.preventDefault();searchDialog.showModal();searchDialog.querySelector('input')?.focus();});searchDialog.querySelector('[data-search-close]')?.addEventListener('click',()=>searchDialog.close());searchDialog.addEventListener('click',event=>{if(event.target===searchDialog)searchDialog.close();});}
const productGallery=document.querySelector('.product-gallery');
if(productGallery){
  const image=productGallery.querySelector('.main-product-image');
  const thumbs=[...productGallery.querySelectorAll('.thumb')];
  const slides=thumbs.map(button=>({src:button.dataset.image,alt:button.querySelector('img')?.alt||image.alt}));
  const progress=productGallery.querySelector('.gallery-progress');
  let current=0;
  const show=index=>{current=(index+slides.length)%slides.length;image.src=slides[current].src;image.alt=slides[current].alt;progress?.setAttribute('aria-valuenow',String(current+1));progress?.style.setProperty('--gallery-position',String(current));progress?.style.setProperty('--gallery-count',String(slides.length));thumbs.forEach((button,i)=>button.setAttribute('aria-pressed',String(i===current)));};
  thumbs.forEach((button,i)=>button.addEventListener('click',()=>show(i)));
  let startX=null;
  image.addEventListener('touchstart',event=>{startX=event.changedTouches[0]?.clientX??null;},{passive:true});
  image.addEventListener('touchend',event=>{if(startX===null)return;const delta=(event.changedTouches[0]?.clientX??startX)-startX;if(Math.abs(delta)>45)show(current+(delta<0?1:-1));startX=null;},{passive:true});
  show(0);
}
document.addEventListener('click',event=>{const button=event.target.closest('[data-quantity-step]');if(!button)return;const input=button.parentElement?.querySelector('input[type="number"]');if(!input)return;const min=Number(input.min||1),max=Number(input.max||99);input.value=String(Math.min(max,Math.max(min,Number(input.value||min)+Number(button.dataset.quantityStep))));input.dispatchEvent(new Event('change',{bubbles:true}));});
document.addEventListener('click',event=>{const button=event.target.closest('[data-card-image]');if(!button)return;const card=button.closest('.product-card');const image=card?.querySelector('.product-image img');if(!image)return;image.src=button.dataset.cardImage;card.querySelectorAll('[data-card-image]').forEach(dot=>dot.setAttribute('aria-pressed',String(dot===button)));});
const quickviewDialog=document.querySelector('.quickview-dialog');
if(quickviewDialog){
  const content=quickviewDialog.querySelector('[data-quickview-content]');
  document.querySelectorAll('[data-quickview-url]').forEach(button=>button.addEventListener('click',async()=>{
    button.disabled=true;
    try{const response=await fetch(button.dataset.quickviewUrl,{headers:{Accept:'text/html'}});if(!response.ok)throw new Error('Product preview unavailable');content.innerHTML=await response.text();quickviewDialog.showModal();}
    catch{window.location.href=button.dataset.quickviewUrl.replace('/quickview/','/product/');}
    finally{button.disabled=false;}
  }));
  quickviewDialog.querySelector('[data-quickview-close]')?.addEventListener('click',()=>quickviewDialog.close());
  quickviewDialog.addEventListener('click',event=>{if(event.target===quickviewDialog)quickviewDialog.close();});
}
const heroTrack=document.querySelector('[data-hero-track]');
if(heroTrack){
  if(matchMedia('(max-width: 767px)').matches){
    heroTrack.querySelectorAll('.hero-panel').forEach(panel=>{panel.inert=false;panel.removeAttribute('aria-hidden');});
  }else{
  const panels=[...heroTrack.querySelectorAll('.hero-panel')];
  const position=heroTrack.querySelector('[data-hero-position]');
  let active=-1;
  const step=()=>Math.max(1,(heroTrack.offsetHeight-window.innerHeight)/panels.length);
  const show=index=>{
    index=Math.max(0,Math.min(panels.length-1,index));
    if(index===active)return;
    active=index;
    panels.forEach((panel,i)=>{const selected=i===index;panel.classList.toggle('is-active',selected);panel.classList.toggle('is-before',i<index);panel.inert=!selected;panel.setAttribute('aria-hidden',String(!selected));});
    heroTrack.classList.toggle('is-main-slide',index===0);
    heroTrack.querySelectorAll('[data-hero-target]').forEach(button=>button.classList.toggle('is-current',Number(button.dataset.heroTarget)===index));
    if(position)position.textContent=`${index+1} / ${panels.length}`;
  };
  const current=()=>{
    return Math.max(0,Math.min(panels.length-1,Math.floor((window.scrollY-heroTrack.offsetTop)/step())));
  };
  const go=index=>{
    index=Math.max(0,Math.min(panels.length-1,index));
    show(index);
    window.scrollTo({top:heroTrack.offsetTop+(index+.08)*step(),behavior:'instant'});
  };
  const moveOne=direction=>{
    if(direction>0&&active===panels.length-1){
      window.scrollTo({top:heroTrack.offsetTop+heroTrack.offsetHeight,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'});
      return;
    }
    go(active+direction);
  };
  let wheelDelta=0;
  let wheelMoved=false;
  let lastWheelAt=0;
  let lastWheelSize=0;
  let wheelMovedAt=0;
  let wheelTaskConsumed=false;
  window.addEventListener('wheel',event=>{
    if(event.ctrlKey||innerWidth<768||!event.deltaY)return;
    const top=heroTrack.offsetTop;
    const bottom=top+heroTrack.offsetHeight;
    const y=window.scrollY;
    if(y<top-2||y>bottom+2||y<=top+2&&event.deltaY<0||y>=bottom-2&&event.deltaY>0)return;
    event.preventDefault();
    if(wheelTaskConsumed)return;
    const now=performance.now();
    const delta=event.deltaY*(event.deltaMode===1?16:event.deltaMode===2?window.innerHeight:1);
    const size=Math.abs(delta);
    const direction=Math.sign(delta);
    // One wheel gesture may deliver several large events while the new slide paints.
    // Keep those events together even if rendering delays one event beyond 110 ms.
    if(wheelMoved&&direction===Math.sign(wheelDelta)&&now-wheelMovedAt<300&&size<=lastWheelSize*1.65){
      lastWheelAt=now;
      return;
    }
    // Trackpads keep emitting small momentum events after a swipe. Those events
    // must not keep the gesture locked when the user starts swiping again.
    const newGesture=now-lastWheelAt>110 ||
      (wheelMoved&&now-wheelMovedAt>65&&size>=18&&size>lastWheelSize*1.65&&
        (lastWheelSize<=8||now-wheelMovedAt>170)) ||
      (wheelMoved&&direction!==Math.sign(wheelDelta));
    if(newGesture){wheelDelta=0;wheelMoved=false;}
    lastWheelAt=now;
    lastWheelSize=size;
    if(wheelMoved)return;
    wheelDelta+=delta;
    if(Math.abs(wheelDelta)<18)return;
    wheelMoved=true;
    wheelMovedAt=now;
    moveOne(Math.sign(wheelDelta));
    wheelTaskConsumed=true;
    setTimeout(()=>{wheelTaskConsumed=false;},0);
  },{passive:false});
  let touchStart=null;
  heroTrack.addEventListener('touchstart',event=>{
    if(event.touches.length!==1)return;
    touchStart={x:event.touches[0].clientX,y:event.touches[0].clientY,active};
  },{passive:true});
  heroTrack.addEventListener('touchmove',event=>{
    if(!touchStart||event.touches.length!==1)return;
    const dx=event.touches[0].clientX-touchStart.x;
    const dy=event.touches[0].clientY-touchStart.y;
    if(Math.abs(dy)>8&&Math.abs(dy)>Math.abs(dx))event.preventDefault();
  },{passive:false});
  heroTrack.addEventListener('touchend',event=>{
    if(!touchStart)return;
    const dx=(event.changedTouches[0]?.clientX??touchStart.x)-touchStart.x;
    const dy=(event.changedTouches[0]?.clientY??touchStart.y)-touchStart.y;
    if(Math.abs(dy)>45&&Math.abs(dy)>Math.abs(dx)){
      show(touchStart.active);
      moveOne(dy<0?1:-1);
    }
    touchStart=null;
  },{passive:true});
  heroTrack.addEventListener('touchcancel',()=>{touchStart=null;},{passive:true});
  heroTrack.querySelector('[data-hero-prev]')?.addEventListener('click',()=>go(active-1));
  heroTrack.querySelector('[data-hero-next]')?.addEventListener('click',()=>go(active+1));
  heroTrack.querySelectorAll('[data-hero-target]').forEach(button=>button.addEventListener('click',()=>go(Number(button.dataset.heroTarget))));
  let scheduled=false;
  window.addEventListener('scroll',()=>{if(scheduled)return;scheduled=true;requestAnimationFrame(()=>{show(current());const amount=Math.max(0,Math.min(1,((window.scrollY-heroTrack.offsetTop)%step())/step()));heroTrack.style.setProperty('--hero-progress',String(amount));scheduled=false;});},{passive:true});
  show(current());
  }
}
const coverShowcase=document.querySelector('[data-cover-rotation]');
if(coverShowcase){
  const frameTemplate=coverShowcase.querySelector('[data-cover-frames]');
  if(frameTemplate)coverShowcase.append(frameTemplate.content.cloneNode(true));
  coverShowcase.classList.add('is-rotating');
  const frames=[...coverShowcase.querySelectorAll('.hero-cover-image')];
  const reducedMotion=matchMedia('(prefers-reduced-motion: reduce)');
  let currentFrame=0;
  let timer=null;
  let focused=false;
  let visible=true;
  const schedule=()=>{
    clearTimeout(timer);
    if(focused||document.hidden||reducedMotion.matches||!visible||innerWidth>=768&&!heroTrack.classList.contains('is-main-slide'))return;
    timer=setTimeout(advance,5000);
  };
  const advance=()=>{
    const outgoing=frames[currentFrame];
    outgoing.classList.remove('is-current');
    outgoing.classList.add('is-leaving');
    outgoing.setAttribute('aria-hidden','true');
    currentFrame=(currentFrame+1)%frames.length;
    const incoming=frames[currentFrame];
    incoming.classList.remove('is-leaving');
    incoming.classList.add('is-current');
    incoming.setAttribute('aria-hidden','false');
    setTimeout(()=>outgoing.classList.remove('is-leaving'),760);
    schedule();
  };
  coverShowcase.addEventListener('focusin',()=>{focused=true;schedule();});
  coverShowcase.addEventListener('focusout',()=>{if(!coverShowcase.contains(document.activeElement)){focused=false;schedule();}});
  document.addEventListener('visibilitychange',schedule);
  window.addEventListener('scroll',()=>requestAnimationFrame(schedule),{passive:true});
  window.addEventListener('resize',schedule,{passive:true});
  reducedMotion.addEventListener('change',schedule);
  if('IntersectionObserver' in window)new IntersectionObserver(entries=>{visible=entries[0].isIntersecting;schedule();},{threshold:.2}).observe(coverShowcase);
  schedule();
}
const saleGrid=document.querySelector('.home-categories');
if(saleGrid){
  const wideGrid=matchMedia('(min-width:768px)');
  const reducedSaleMotion=matchMedia('(prefers-reduced-motion: reduce)');
  const syncGridArtwork=()=>saleGrid.classList.toggle('is-sliced',wideGrid.matches);
  syncGridArtwork();
  wideGrid.addEventListener('change',syncGridArtwork);
  if('IntersectionObserver' in window&&!reducedSaleMotion.matches){
    saleGrid.classList.add('is-awaiting-assembly');
    const saleObserver=new IntersectionObserver(entries=>{
      if(!entries[0].isIntersecting)return;
      saleGrid.classList.add('is-assembled');
      saleObserver.disconnect();
    },{threshold:.08});
    saleObserver.observe(saleGrid);
  }else saleGrid.classList.add('is-assembled');
}
const shippingToggle=document.querySelector('[data-shipping-toggle]');
const shippingFields=document.querySelector('[data-shipping-fields]');
if(shippingToggle&&shippingFields){
  const sync=()=>{shippingFields.hidden=!shippingToggle.checked;shippingFields.querySelectorAll('[name="shipping_first_name"],[name="shipping_last_name"],[name="shipping_line1"],[name="shipping_city"],[name="shipping_country"]').forEach(field=>field.required=shippingToggle.checked);};
  shippingToggle.addEventListener('change',sync);sync();
}
const checkoutForm=document.querySelector('[data-checkout-form]');
if(checkoutForm){
  const billingCountry=checkoutForm.querySelector('[data-billing-country]');
  const differentCountry=checkoutForm.querySelector('[data-shipping-country]');
  const shippingText=checkoutForm.querySelector('[data-shipping-rate]');
  const totalText=checkoutForm.querySelector('[data-order-total]');
  const payButton=checkoutForm.querySelector('button[type="submit"]');
  const unavailable=checkoutForm.querySelector('[data-payment-unavailable]');
  const baseCents=Number(checkoutForm.dataset.orderSubtotal)-Number(checkoutForm.dataset.orderDiscount);
  let sequence=0;
  const refresh=async()=>{
    const country=shippingToggle?.checked?differentCountry?.value:billingCountry?.value;
    const request=++sequence;
    if(!country){shippingText.textContent='Select a country';payButton.disabled=true;return;}
    try{
      const response=await fetch(`/api/shipping/?country=${encodeURIComponent(country)}`,{headers:{Accept:'application/json'}});
      if(!response.ok)throw new Error('quote failed');
      const quote=await response.json();if(request!==sequence)return;
      if(!quote.available){shippingText.textContent='Unavailable';payButton.disabled=true;return;}
      const costCents=Math.round(Number(quote.cost)*100);
      shippingText.textContent=`${quote.title}: R${(costCents/100).toFixed(2)}`;
      totalText.textContent=`R${((baseCents+costCents)/100).toFixed(2)}`;
      const canPay=checkoutForm.dataset.paymentReady==='1'||baseCents+costCents<=0;
      payButton.disabled=!canPay;
      if(unavailable)unavailable.hidden=canPay;
    }catch{if(request!==sequence)return;shippingText.textContent='Unable to calculate shipping';payButton.disabled=true;}
  };
  billingCountry?.addEventListener('change',refresh);
  differentCountry?.addEventListener('change',refresh);
  shippingToggle?.addEventListener('change',refresh);
  refresh();
}

const campaign = document.querySelector('.mv-hero');
if (campaign) {
  const slides = campaign.querySelector('template').content.children;
  let index = 0;
  for (const button of campaign.querySelectorAll('[data-step]')) {
    button.addEventListener('click', () => {
      index = (index + Number(button.dataset.step) + slides.length) % slides.length;
      const slide = slides[index].dataset;
      campaign.classList.toggle('mv-alternate', index !== 0);
      campaign.querySelector('source').srcset = slide.image;
      campaign.querySelector('img').src = slide.desktop;
      campaign.querySelector('h1').textContent = slide.title;
      campaign.querySelector('p').textContent = slide.description;
      campaign.querySelector('a').href = slide.link;
    });
  }
}
document.querySelector('#mobile-menu')?.addEventListener('click', () => {
  mobileMenu.hidden = true;
  menuButton.setAttribute('aria-expanded', 'false');
});

const dockBuy = document.querySelector('.store-dock button');
const purchaseActions = document.querySelector('#purchase-form .pd-actions');
if (dockBuy && purchaseActions) {
  const syncPurchase = () => {
    dockBuy.hidden = purchaseActions.getBoundingClientRect().bottom > 0;
  };
  window.addEventListener('scroll', syncPurchase, {passive:true});
  window.addEventListener('resize', syncPurchase);
  new ResizeObserver(syncPurchase).observe(document.body);
  window.addEventListener('pageshow', syncPurchase);
  syncPurchase();
  dockBuy.form.addEventListener('invalid', event => {
    event.target.scrollIntoView({block:'center'});
  }, true);
}
