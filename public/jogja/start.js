'use strict';
root.dataset.tema=load('theme','terang');
document.addEventListener('click',e=>{
 const target=e.target,b=target.closest('[data-act],[data-pop],a[href^="#"]');
 hideTip();
 if(!b){const row=target.closest('[data-href]');if(row&&!target.closest('button,a,input,label,select,textarea,summary'))go(row.dataset.href);return}
 if(b.disabled||b.closest('[inert]'))return;
 if(b.dataset.pop){e.preventDefault();const same=dropdown?.btn===b;closePop();if(!same)openers[b.dataset.pop]?.(b,b.dataset);return}
 const d={...b.dataset,parent:dropdown?.btn.dataset.id};
 if(dropdown&&b.closest('.rng,.v3-calendar')){if(d.act&&interactions[d.act]){e.preventDefault();interactions[d.act](b,d,e)}return}
 if(dropdown)closePop();
 if(d.act&&interactions[d.act]){e.preventDefault();interactions[d.act](b,d,e);return}
 if(b.tagName==='A'&&b.getAttribute('href').startsWith('#')){e.preventDefault();go(b.getAttribute('href'))}
});
document.addEventListener('pointerdown',e=>{
 if(dropdown&&!dropdown.el.contains(e.target)&&!dropdown.btn.contains(e.target))closePop();
 if(panel&&!topDlg()&&!e.target.closest('.wp,.pk,.pop,.wp-b'))closePanel()
},true);
document.addEventListener('pointerover',e=>{if(e.pointerType!=='touch')hint(e.target.closest('[data-tip]'))});
document.addEventListener('focusin',e=>{if(e.target.matches(':focus-visible'))hint(e.target.closest('[data-tip]'))});
for(const ev of ['pointerout','focusout','scroll'])document.addEventListener(ev,hideTip,true);
document.addEventListener('keydown',e=>{
 const k=e.key.toLowerCase(),mod=e.ctrlKey||e.metaKey;
 if(k==='escape'){hideTip();if(dropdown){e.preventDefault();closePop(true);return}if(topDlg()){e.preventDefault();closeDialog();return}if(panel){e.preventDefault();closePanel();$('.pk')?.focus();return}}
 if(e.defaultPrevented||e.isComposing)return;
 if(mod&&k==='s'&&!e.altKey&&topDlg()?.querySelector('form [name="legalForm"]')&&path[0]==='pengaturan'&&path[1]==='perusahaan'){
  e.preventDefault();if(!e.repeat&&!topDlg().dataset.busy)topDlg().querySelector('form').requestSubmit();return
 }
 if(k==='?'&&!mod&&!e.altKey&&!topDlg()&&!e.target.closest('input,textarea,select,[contenteditable=true],[role=textbox]')){
  e.preventDefault();interactions.keys();return
 }
 if(mod&&k==='k'){e.preventDefault();palette();return}
 if(!entryRequired&&mod&&k==='b'&&!topDlg()&&!/INPUT|TEXTAREA/.test(e.target.tagName)){e.preventDefault();fold();return}
 const box=e.target.closest('.menu,.tabs');
 if(box&&['ArrowDown','ArrowUp','ArrowLeft','ArrowRight','Home','End'].includes(e.key)){
  const list=$$('a,button:not(:disabled)',box).filter(x=>x.getClientRects().length);if(!list.length)return;e.preventDefault();
  const i=list.indexOf(e.target),n=e.key==='Home'?0:e.key==='End'?list.length-1:(i+list.length+(['ArrowDown','ArrowRight'].includes(e.key)?1:-1))%list.length;
  list[n].focus();if(list[n].getAttribute('role')==='tab')list[n].click();return
 }
 if(k==='tab'&&(dropdown||panel&&$('.wp-lembar')&&!topDlg())){
  const w=dropdown?.el||$('.wp-lembar'),list=$$('a[href],button,input,select,textarea,[tabindex="0"]',w).filter(t=>t.offsetWidth&&t.tabIndex>=0&&!t.matches(':disabled,[inert] *'));
  if(list.length&&((!e.shiftKey&&e.target===list.at(-1))||(e.shiftKey&&e.target===list[0]))){e.preventDefault();list[e.shiftKey?list.length-1:0].focus()}
 }
 if(!entryRequired&&!AppData.limited()&&!e.target.closest('.v3-calendar'))controller.key?.(e,k,mod)
});
window.addEventListener('hashchange',()=>{if(location.hash.slice(1)!==route){if(controller.guard?.(location.hash,()=>render())){history.replaceState(null,'','#'+route);return}render(false,true)}});
window.addEventListener('resize',()=>{
 hideTip();U.level();
 const drawer=$('dialog.drawer[open]');
 if(drawer&&$('.shell .side')?.getClientRects().length)closeDialog(drawer);
 controller.resize?.();positionLayers()
});
window.addEventListener('pageshow',e=>{if(e.persisted)render()});
if(!location.hash)history.replaceState(null,'','#'+registry.hash);
AppData.install();
render();Bridge.after();


// Use the native figure tiers only when the actual currency string needs the space.
(()=>{
 let frame;
 function fitFigures(){
  const list=$$('.stat-v').filter(x=>x.querySelector('.amt'));
  for(const n of list)n.classList.remove('tight','tighter','widest','separate');
  for(const level of ['tight','tighter','separate','widest']){
   const too=list.filter(n=>{const box=n.parentElement,style=getComputedStyle(box);return n.clientWidth&&n.querySelector('.amt').getBoundingClientRect().width>box.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)+.5});
   if(!too.length)break;
   for(const n of too)n.classList.add(level)
  }
 }
 const queue=()=>{cancelAnimationFrame(frame);frame=requestAnimationFrame(fitFigures)};
 AppData.steps.push(queue);window.addEventListener('resize',queue);document.fonts.ready.then(queue);queue()
})();
