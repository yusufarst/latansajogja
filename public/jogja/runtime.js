'use strict';
const U=window.NativeUI,{h,raw,icon,at,card,banner,empty,st,facts,head,crumb,avatar}=U;
const $=(s,r=document)=>r.querySelector(s),$$=(s,r=document)=>Array.from(r.querySelectorAll(s));
const root=document.documentElement,isK=root.dataset.product==='kasir',brand=isK?'Kasir Latansa':'Latansa Jogja',params=new URLSearchParams(location.search);
const user=boot.actor,role=user.role,isOwner=role==='owner',isCashier=false,actor=user.id,restricted=false;
const norm=v=>String(v??'').trim().toLowerCase(), fmt=n=>new Intl.NumberFormat('id-ID',{maximumFractionDigits:3}).format(n),rp=n=>'Rp\u00a0'+fmt(n),amount=n=>h`<span class="num amt">${rp(n)}</span>`;
const sum=(list,f=x=>x)=>list.reduce((v,x)=>v+f(x),0),dateID=v=>v?new Intl.DateTimeFormat('id-ID',{dateStyle:'medium',timeZone:'Asia/Jakarta'}).format(new Date(v+'T08:00:00+07:00')):'–';
const datestring=()=>new Date(Date.now()+7*3600000).toISOString().slice(0,10),timeID=()=>new Date().toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit'});
const unique=()=>crypto.randomUUID(),mobile=()=>matchMedia('(max-width:760px)').matches;
const baseKey='jogja.pref.'+actor+'.',storePrefix='usaha';
const preference=k=>/^(rail|theme|(?:visits-|hide-|personal:resume:).+|read|personal:device|personal:unread|language|lang)$/.test(k);
function load(key,def){if(Object.hasOwn(registry.store,key))return structuredClone(registry.store[key]);if(preference(key))try{return JSON.parse(localStorage.getItem(baseKey+key))??def}catch{}return def}
function save(key,val){if(!preference(key))return false;try{localStorage.setItem(baseKey+key,JSON.stringify(val));return true}catch{return false}}
const B=(label,action,ic,kind='',cfg={})=>U.btn(label,{...action?.startsWith('#')?{href:action}:{act:action||null},icon:ic||null,kind,...cfg});
const IB=(ic,title,action,cfg={})=>U.iconBtn(ic,title,{face:'utility',...action?.startsWith('#')?{href:action}:{act:action||null},...cfg});
const more=(pop,id='',name='Tindakan lain')=>IB('more',name,null,{pop,small:true,data:{id}});
const closeBtn=(label='Batal')=>B(label,'dlg-x'), send=(label,icon,kind='p',id='')=>B(label,null,icon,kind,{type:'submit',data:{action:id||null}});
const opt=(items,val)=>items.map(v=>{const [k,t]=Array.isArray(v)?v:[v,v];return h`<option value="${k}"${at({selected:String(k)===String(val)})}>${t}</option>`});
function field(id,label,value='',o={}){
 const attr=at({id:'f-'+id,name:id,class:o.options?'sel':'in',required:!!o.required,disabled:!!o.disabled,readonly:!!o.readonly,autocomplete:'off','aria-label':label,placeholder:o.ph,step:o.step,min:o.min,max:o.max,maxlength:o.limit??(o.area?1200:180),inputmode:o.mode,'data-field':id});
 return h`<div class="fld ${o.full?'full':''}"><label class="flab" for="f-${id}"><span>${label}</span>${o.optional?h`<span class="muted small">opsional</span>`:''}${o.from?h`<span class="push muted small">${o.from}</span>`:''}</label>${o.options?h`<select${attr}>${opt(o.options,value)}</select>`:o.area?h`<textarea${attr} rows="${o.rows||3}">${value}</textarea>`:h`<input${attr} type="${o.type||'text'}" value="${value}">`}${o.note?h`<small class="muted">${o.note}</small>`:''}</div>`
}
const find=(label,id='find',q='')=>h`<label class="find">${icon('search')}<input type="search" class="in" id="${id}" placeholder="${label}" aria-label="${label}" value="${q}" autocomplete="off"></label>`;
const pick=(id,title,values,value)=>h`<select class="sel" id="${id}" aria-label="${title}">${opt(values,value)}</select>`;
const bar=(left,right='')=>h`<div class="bar">${left}${right?h`<div class="push row">${right}</div>`:''}</div>`;
const segment=(items,now,id)=>h`<div class="segc" role="group" aria-label="${id}">${items.map(([key,label,ic])=>h`<button type="button" data-act="${id}" data-id="${key}" aria-pressed="${String(key===now)}" aria-label="${label}"${at({'data-tip':ic?label:null})}>${ic?icon(ic):label}</button>`)}</div>`;
const choice=(id,label,on=false,disabled=false)=>h`<label class="checkline"><input type="checkbox" name="${id}"${at({checked:on,disabled})}>${label}</label>`;
const nav=(key,label,ic,part=false,href='#'+key)=>({key,label,icon:ic,href,part});
const tabs=(rows,v,label='Bagian')=>[rows.filter(Boolean).map(([id,name,n,href])=>({label:name,n,href:href||'#'+id,on:v===id})),label];
const tbl=(rows,cols,o={})=>U.table({rows,cols:cols.filter(Boolean),plain:true,empty:empty('Tidak ditemukan','Coba kata lain atau ubah filter.',null,'search'),...o});
const col=(label,cell,other={})=>({label,cell,k:label,...other});
const bodyCard=(content,top='')=>card('',h`${top}${content}`,{flush:true});
const page=(title,body,nav,extra={})=>({title,body,nav,...extra});
const infoTrail=items=>h`<ol class="tl tl-c">${items.map(([title,sub,n=user.name])=>h`<li>${avatar(n)}<div><p><b class="strong">${n}</b> ${title}</p><p class="muted small">${sub}</p></div></li>`)}</ol>`;
const denied=()=>page('Akses terbatas',bodyCard(empty('Halaman tidak tersedia','Buka halaman sesuai peran dan perusahaan Anda.',B('Kembali',isCashier?'#kasir':'#beranda'),'lock')),'');
const app=$('#app');let route='',path=[],panel=null,controller=null,ctrl=null,view=null,context=null,lastFocus=null,toastId,toastTick,dropdown=null;
const interactions={},openers={},handlers={},on=(id,fn)=>interactions[id]=fn,openWith=(id,fn)=>openers[id]=fn;
const noteRead=new Set(load('read',[]));
function markRead(list){list.forEach(x=>noteRead.add(x.id));save('read',[...noteRead]);if(ctrl){ctrl.notes.forEach(x=>x.readAt=noteRead.has(x.id));const el=$('.top [data-pop=lonceng]');if(el)el.outerHTML=String(IB('bell','Pemberitahuan',null,{pop:'lonceng',n:ctrl.notes.filter(t=>!t.readAt).length}))}}
function tell(message,tone='ok'){
 clearTimeout(toastTick);const t=$('#toasts');t.innerHTML=String(h`<div class="toast ${tone}" role="status">${U.toastText({text:message,tone})}${IB('x','Tutup','hide-toast',{small:true})}</div>`);
 if(!t.matches(':popover-open'))t.showPopover();
 // Keep the live message clear of active bottom actions and any sticky editor toolbar.
 let inset=16;
 for(const n of $$('.dlg-f,.stp-f,.v3-actions,.doc-bb,.wh-cart-foot,.wh-cart-m,.wh-sum,.wh-cta,[data-v3-dock]')){
  const rect=n.getBoundingClientRect();
  if(rect.width&&rect.top>innerHeight*.55&&rect.top<innerHeight&&rect.bottom>=innerHeight-80)inset=Math.max(inset,innerHeight-rect.top+12)
 }
 t.style.setProperty('--v3-lift',inset+'px');toastTick=setTimeout(hideToast,3600)
}
function hideToast(){const t=$('#toasts');if(t.matches(':popover-open'))t.hidePopover();t.replaceChildren()}
on('hide-toast',hideToast);
function menu(items){return h`<div class="menu" data-menu>${items.filter(Boolean).map(x=>{
 if(x==='-')return h`<hr role="separator">`;
 if(x.title)return h`<div class="t">${x.title}</div>`;
 const [act,label,ic,id,sub,k,danger]=x;const inner=h`${ic?icon(ic):''}<span>${label}${sub?h`<small>${sub}</small>`:''}</span>${k?h`<span class="k">${k}</span>`:''}`;
 return act.startsWith('#')?h`<a href="${act}" class="${danger?'d':''}">${inner}</a>`:h`<button class="${danger?'d':''}" type="button" data-act="${act}" data-id="${id??''}">${inner}</button>`
})}</div>`}
function closePop(focus=false){if(!dropdown)return;const {el,btn}=dropdown;dropdown=null;el.remove();btn.setAttribute('aria-expanded','false');btn.removeAttribute('aria-controls');btn.removeAttribute('data-live');if(focus&&btn.isConnected)btn.focus({preventScroll:true})}
function pop(btn,content,options={}){
 if(!btn||!content)return;closePop();hideTip();const el=document.createElement('div');el.className='pop '+(options.cls||'');el.id='pop-'+(btn.dataset.pop||'actions');el.popover='manual';el.setAttribute('role','dialog');el.setAttribute('aria-label',options.title||btn.getAttribute('aria-label')||btn.innerText||'Pilihan');
 if(options.width)el.style.width='min('+options.width+'px, calc(100vw - 24px))';
 el.innerHTML=String(content);Languages.apply(el);(btn.closest('dialog')||document.body).append(el);
 if(el.classList.contains('company-choices')||el.querySelector('.menu')&&!el.querySelector('.rng'))el.classList.add('keep');
 el.showPopover();btn.setAttribute('data-live','');btn.setAttribute('aria-expanded','true');btn.setAttribute('aria-controls',el.id);
 dropdown={el,btn,options};U.place(el,btn,options.align||'start',options.side||'');
 const focusable=sel=>$$(sel,el).find(n=>!n.disabled&&n.getClientRects().length&&getComputedStyle(n).visibility!=='hidden');
 const first=(btn.dataset.pop==='akun'&&focusable('.menu a[href],.menu button'))||focusable('[autofocus],input:not([type=hidden])')||focusable('[role=option][aria-selected=true],.company-choices [aria-pressed=true],button[tabindex="0"]')||focusable('button,a[href],select,[tabindex="0"]');
 first?.focus({preventScroll:true})
}
let positionFrame=0;
function positionLayers(ev){
 if(!dropdown&& !document.querySelector('dialog[open][data-anchored]'))return;
 if(dropdown&&ev?.type==='scroll'&&dropdown.el.contains(ev.target))return;
 cancelAnimationFrame(positionFrame);
 positionFrame=requestAnimationFrame(()=>{
  if(dropdown){
   const {el,btn,options}=dropdown;
   const r=btn.getBoundingClientRect();
   if(!btn.isConnected||!btn.getClientRects().length||r.bottom<0||r.top>innerHeight)closePop();
   else U.place(el,btn,options.align||'start',options.side||'');
  }
  for(const el of $$('dialog[open][data-anchored]')){
   if(el._anchor?.isConnected&&innerWidth>640)U.place(el,el._anchor,'start');
   else for(const key of ['left','top','max-height'])el.style.removeProperty(key);
  }
 });
}
document.addEventListener('scroll',positionLayers,true);
window.visualViewport?.addEventListener('resize',positionLayers);
window.visualViewport?.addEventListener('scroll',positionLayers);
const topDlg=()=>$$('dialog[open]').at(-1);
// The active layer owns Tab. The native dialog boundary can otherwise lead into browser chrome.
document.addEventListener('keydown',event=>{
 if(event.key!=='Tab'||event.defaultPrevented||event.isComposing||event.ctrlKey||event.metaKey||event.altKey)return;
 const layer=dropdown?.el||topDlg();
 if(!layer||!layer.contains(event.target))return;
 const stops=$$('a[href],button,input,textarea,select,[tabindex],[contenteditable=true],summary',layer)
  .filter(el=>el.tabIndex>=0&&!el.matches(':disabled')&&!el.closest('[hidden],[inert]')&&el.getClientRects().length&&getComputedStyle(el).visibility==='visible')
  .filter(el=>!el.matches('input[type=radio][name]')||el.checked||!$$('input[type=radio]:checked',layer).some(r=>r.name===el.name&&r.form===el.form));
 const reverse=event.shiftKey,edge=reverse?stops[0]:stops.at(-1);
 if(event.target!==edge&&stops.includes(event.target))return;
 event.preventDefault();
 (reverse?stops.at(-1):stops[0])?.focus()
});
function closeDialog(d=topDlg(),accepted=false){if(!d)return;closePop();if(!accepted&&d._guard&&d._changed){confirmAction('Buang perubahan?','Isian yang belum disimpan akan hilang.','Buang perubahan',()=>closeDialog(d,true),true,'Tetap di sini');return}d.close();d.remove();d._after?.(accepted)}
function modal(title,body,foot='',submit=null,options={}){
 closePop();hideTip();const el=document.createElement('dialog');el.className='dlg '+(options.cls||'');el.style.setProperty('--w',(options.width||520)+'px');el.setAttribute('aria-label',title);el.setAttribute('closedby','closerequest');el._after=options.after;el._guard=options.guard;
 const inside=h`${options.bare?'':h`<header class="dlg-h"><div class="grow"><div class="dlg-t"><h2 tabindex="-1">${title}</h2>${options.titleExtra||""}</div>${options.text?h`<p>${options.text}</p>`:''}</div>${IB('x','Tutup','dlg-x')}</header>`}<div class="${options.bare?'':'dlg-b'}">${body}<div class="err" data-error role="alert" hidden></div></div>${foot?h`<footer class="dlg-f">${foot}</footer>`:''}`;
 el.innerHTML=String(submit?h`<form class="dw" autocomplete="off">${inside}</form>`:h`<div class="dw">${inside}</div>`);
 el.addEventListener('cancel',ev=>{ev.preventDefault();if(dropdown)closePop(true);else closeDialog(el)});
 el.addEventListener('input',()=>{el._changed=true;const msg=$('[data-error]',el);if(msg)msg.hidden=true});
 el.addEventListener('pointerdown',ev=>{if(ev.target===el){const r=el.getBoundingClientRect();if(ev.clientX<r.left||ev.clientX>r.right||ev.clientY<r.top||ev.clientY>r.bottom)closeDialog(el)}});
 if(submit)$('form',el).onsubmit=async e=>{
  e.preventDefault();if(el._waiting)return;el._waiting=true;
  try{await submit(Object.fromEntries(new FormData(e.target)),el,e)}
  catch{if(el.open)warn('Perubahan belum tersimpan. Periksa isian dan coba lagi.',el);else tell('Perubahan belum tersimpan. Coba lagi.','bad')}
  finally{el._waiting=false}
 };
 Languages.apply(el);document.body.append(el);el.showModal();
 if(options.anchor){el.dataset.anchored='';el._anchor=options.anchor;if(innerWidth>640)U.place(el,options.anchor,'start')}
 const first=$('[autofocus]:not(:disabled)',el)||$('input:not([type=hidden]):not([disabled]),textarea',el);if(!mobile()||first?.hasAttribute('autofocus'))first?.focus({preventScroll:true});
 return el
}
function warn(text,d=topDlg()){const el=d&&$('[data-error]',d);if(!el){tell(text,'bad');return false}el.hidden=false;el.textContent=text;el.scrollIntoView({block:'nearest'});return false}
function confirmAction(title,body,label,fn,danger=false,cancel='Batal'){
 const el=modal(title,body,h`${closeBtn(cancel)}${send(label,null,danger?'dp':'p')}`,(_,d)=>{closeDialog(d,true);fn()},{width:446});return el
}
on('dlg-x',btn=>closeDialog(btn.closest('dialog')));
function go(to,replace=false){
 to='#'+to.replace(/^#/,'');
 if(controller?.guard?.(to,()=>go(to,replace)))return;
 if(location.hash!==to)history[replace?'replaceState':'pushState'](null,'',to);
 render(false,true)
}
function render(keep=false,focus=false){
 const before=$('.main')?.scrollTop||scrollY,prev=$('.side .nav')?.scrollTop||0;
 closePop();hideTip();if(!keep){hideToast();panel=null;}
 for(const d of $$('dialog[open]').reverse())closeDialog(d,true);
 const dest=location.hash.slice(1)||controller.home;
 if(dest.split('/')[0]==='akun'&&route&&!['akun','masuk','verifikasi'].includes(path[0]))accountReturn='#'+route;
 route=dest;path=route.split('/');context=null;
 if(['masuk','verifikasi'].includes(path[0])){location.replace('/dashboard');return}
 if(Bridge.protected?.(path))return;
 const limit=AppData.limited();view=limit?AppData.limitView(limit):AppData.page()||controller.page()||denied();const prefs=(!limit&&controller.prefs?.())||{pins:[],recents:[]};prefs.rail=!!load('rail',false);
 ctrl={user,brand,items:limit?[...(limit==='first-company'?[nav('pengaturan','Perusahaan','building',false,'#pengaturan/perusahaan')]:[]),nav('akun','Profil dan keamanan','user')]:controller.navigation(),counts:!limit&&controller.counts?.()||{},preferences:prefs,projects:!limit&&controller.projects?.()||[],company:!limit&&controller.company?.()||'',meta:context?.meta||'',actions:context?.actions||'',notes:(limit?[]:controller.notifications()).map(n=>({...n,readAt:noteRead.has(n.id)}))};
 view.route=path[0];document.title=view.title+' · '+brand;
 app.innerHTML=String(U.layout(ctrl,view,context?{open:false,mode:'kartu'}:null));
 // Use the visible caption itself for the accessible name. Keep the key legend a separate word.
 const search=$('.top .cmd',app);
 if(search&&$('span',search)?.textContent.trim()){
  search.removeAttribute('aria-label');
  $('kbd',search)?.before(document.createTextNode(' '))
 }
 // A collapsed group can retain layout boxes before its link text is painted.
 // Preserve the exact authored caption in the accessible name across disclosure changes.
 for(const link of $$('#native-fields details a.btn[href]:not([aria-label]):not([aria-labelledby])',app)){
  const caption=$(':scope > span',link)?.textContent.trim();
  if(caption)link.setAttribute('aria-label',caption)
 }
 const mobileTitle=$('.top.bare .h');if(mobileTitle){const extra=document.createElement('span');extra.className='short-brand';extra.textContent=brand;mobileTitle.after(extra)}
 const side=$('.side .nav');if(side){side.scrollTop=prev;const selected=$('[aria-current]',side);if(selected&&(selected.offsetTop+selected.offsetHeight>side.clientHeight+side.scrollTop||selected.offsetTop<side.scrollTop))selected.scrollIntoView({block:'nearest'})}
 U.bind();AppData.bind();Languages.apply(app);if(context&&panel)controller.panel?.(panel);if(!limit)controller.bind?.();if(keep)$('#main').scrollTop=before;else window.scrollTo(0,0);if(focus&&!$('input:focus'))$('#main').focus({preventScroll:true})
}
function repaint(){render(true)}
function closePanel(){controller?.hidePanel?.();panel=null}
function fold(){if(entryRequired)return;const rail=!load('rail',false);save('rail',rail);repaint();$('.shell .fold')?.focus({preventScroll:true})}
on('rail',fold);on('skip',()=>$('#main').focus());on('drawer',()=>{
 const d=document.createElement('dialog');d.className='drawer';d.setAttribute('aria-label','Menu utama');d.innerHTML=String(U.drawer());document.body.append(d);d.oncancel=e=>{e.preventDefault();if(dropdown)closePop(true);else closeDialog(d)};d.onpointerdown=e=>{if(e.target===d)closeDialog(d)};Languages.apply(d);d.showModal();
 const nav=$('nav.nav',d),active=$('.pj[aria-current]',d)||$('.pj',d);
 if(nav&&active){
  const bounds=nav.getBoundingClientRect(),row=active.getBoundingClientRect();
  if(row.bottom>bounds.bottom||row.top<bounds.top)nav.scrollTop+=row.bottom-bounds.bottom+12;
 }
});on('drawer-close',b=>closeDialog(b.closest('dialog')));
openWith('bagian',b=>{const t=$('#'+CSS.escape(b.dataset.id));pop(b,menu($$('a,button',t).map((n,i)=>n.getClientRects().length&&['tab-jump',n.innerText||n.getAttribute('aria-label'),n.matches('[aria-current=page],[aria-selected=true]')?'check':'',i])))});
on('tab-jump',(b,d)=>{const t=document.getElementById(d.parent);if(t)$$('a,button',t)[d.id]?.click()});

let accountReturn=null,searchList=[],searchAt=0;const entryRequired=false;
function palette(mode='all'){
 if(AppData.limited())return tell('Periksa akses di menu akun.','warn');
 if(entryRequired||topDlg()?.classList.contains('cmdk'))return;
 if(topDlg()?.classList.contains('drawer'))closeDialog();if(topDlg())return;
 const prompt=mode==='projects'?'Cari proyek atau klien':isK?'Cari halaman, produk, SKU, atau transaksi':'Cari halaman, proyek, klien, atau dokumen';
 const all=[...mode==='all'?controller.navigation().map(x=>({group:'Halaman',label:x.label,href:x.href,icon:x.icon})):[],...controller.search(mode),...AppData.results(mode)];
 const d=modal('Cari di '+brand,h`<div class="pop-h search-head" style="border-bottom:1px solid var(--line-2);padding-bottom:12px"><div class="find grow">${icon('search')}<input class="in" id="cmdq" autofocus role="combobox" aria-expanded="true" aria-controls="cmdl" aria-label="${prompt}" placeholder="${mobile()?(mode==="projects"?"Cari proyek atau klien":isK?"Cari produk atau transaksi":"Cari proyek atau dokumen"):prompt}" autocomplete="off"></div>${IB('x','Tutup','dlg-x')}</div><div class="opts" id="cmdl" role="listbox" aria-label="Hasil" style="max-height:min(440px,60dvh);padding:6px 8px 10px"></div><p class="sr" role="status" data-result-count></p>`,'',null,{width:600,cls:'cmdk',bare:true});
 const inp=$('#cmdq',d),box=$('#cmdl',d);

 const st={wide:null,q:'',list:[],more:{},at:0};
 const mark=()=>{
  const active=box.querySelectorAll('.opt1');
  active.forEach((el,i)=>{el.classList.toggle('at',i===searchAt);el.setAttribute('aria-selected',String(i===searchAt))});
  if(active[searchAt]){
   inp.setAttribute('aria-activedescendant',active[searchAt].id);
   active[searchAt].scrollIntoView({block:'nearest'});
  }else inp.removeAttribute('aria-activedescendant');
 };
 function show(reset=true){
  st.q=norm(inp.value);if(reset){st.wide=null;searchAt=0}
  const groups=new Map(),hits=all.filter(x=>x&&(!x.only||st.q)&&
   (x.always||norm([x.label,Languages.also(x.label),x.sub,x.terms,x.keys].filter(Boolean).join(' ')).includes(st.q)));
  if(st.q){
   // A named page or action precedes partial hits in a project's client or summary.
   const exact=x=>norm(x.label)===st.q||norm(Languages.also(x.label))===st.q;
   hits.sort((x,y)=>Number(exact(y))-Number(exact(x)))
  }
  for(const row of hits){
   const group=row.group||'Halaman';
   if(!groups.has(group))groups.set(group,[]);
   groups.get(group).push(row);
  }
  st.list=[];st.more=Object.create(null);
  for(const [group,rows]of groups){
   if(st.q){
    const matches=x=>norm(x.label).includes(st.q)||norm(Languages.also(x.label)).includes(st.q);
    rows.sort((x,y)=>Number(matches(y))-Number(matches(x)));
   }
   const limit=st.wide===group?rows.length:st.q?7:5;
   st.list.push(...rows.slice(0,limit).map(row=>({...row,group})));
   if(st.q)st.more[group]=rows.length;

  }
  searchList=st.list;
  st.at=searchAt=Math.min(searchAt,Math.max(0,st.list.length-1));
  let g=null;
  box.innerHTML=String(h`${st.list.map(
                (x, i) =>
                  h`${x.group !== g ? ((g = x.group), h`<div class="muted small strong" style="padding:9px 9px 3px" role="presentation">${x.group}</div>`)
                    : ''}<div class="opt1 ${i === st.at ? 'at'
                      : ''}" role="option" id="cmd-${i}" data-i="${i}" aria-selected="${String(
                        i === st.at)}">${U.icon(
                          x.icon || 'file')}<span class="grow clip">${x.label}</span>${x.sub ? h`<span class="push clip" style="max-width:48%">${x.sub}</span>`
                            : ''}</div>${(st.list[i + 1] || {}).group !== x.group && st.more[x.group] > st.list.filter((q) => q.group === x.group).length
                              ? h`<button type="button" class="lk small" style="padding:6px 9px" data-more="${x.group}">Tampilkan ${st.more[x.group] - st.list.filter(
                                (q) => q.group === x.group)
                                .length} lainnya</button>`
                              : ''}`)}${st.list.length
                  ? ''
                  : U.empty('Tidak ditemukan', 'Coba kata lain atau nomor.', null, 'search')}`);
  const status=$('[data-result-count]',d);
  status.textContent=st.q?(hits.length?hits.length+' hasil':'Tidak ditemukan'):'';
  Languages.apply(box);Languages.apply(status);
  if(reset)box.scrollTop=0;
  if(searchList.length)inp.setAttribute('aria-activedescendant','cmd-'+searchAt);
  else inp.removeAttribute('aria-activedescendant');
 }
 function select(i){const x=searchList[i];if(x){closeDialog(d,true);x.run?x.run():go(x.href)}}
 inp.oninput=()=>show();
 inp.onkeydown=e=>{
  if(e.isComposing)return;
  const n=searchList.length,ends=!inp.value&&(e.key==='Home'||e.key==='End');
  if(ends||e.key==='ArrowDown'||e.key==='ArrowUp'){
   e.preventDefault();
   if(n){searchAt=ends?(e.key==='Home'?0:n-1):(searchAt+(e.key==='ArrowDown'?1:-1)+n)%n;mark()}
  }else if(e.key==='Enter'){e.preventDefault();select(searchAt)}
 };
 box.onclick=e=>{
  const m=e.target.closest('[data-more]');
  if(m){st.wide=m.dataset.more;show(false);inp.focus({preventScroll:true});return}
  const x=e.target.closest('[data-i]');if(x)select(+x.dataset.i)
 };
 show();inp.focus()
}
on('palette',()=>palette());
// Native account popover. Above even for the compact rail (OV-08).
openWith('akun',b=>pop(b,h`<div class="pop-h">${avatar(user.name,{id:user.id,big:true})}<div class="grow">
 <b class="clip" style="display:block">${user.name}</b><div class="pop-me-meta"><span class="muted small clip">${user.job}</span></div>
 <span class="muted small clip" style="display:block">${AppData.profile().email}</span></div></div>${menu([
 ['#akun','Profil dan keamanan','settings'],isOwner&&['#pengaturan/cadangan','Backup & pemulihan','database'],['keys','Pintasan papan tombol','keyboard']
 ])}<div class="lng"><span id="lng-l">Bahasa</span>${Languages.options('lng-l')}</div>${menu([['leave','Keluar','logout',null,null,null,true]])}`,
 {title:'Akun',cls:'v3-account keep',side:'above',width:264}));
const keyFacts=()=>facts([['Ctrl K','Cari di '+brand],['Ctrl B','Ciutkan atau lebarkan sidebar'],['Esc','Tutup menu atau panel'],...isK?[['F9','Bayar dari kasir'],['3* lalu Enter','Jumlah untuk pemindaian berikutnya']]:[['Ctrl S','Simpan draf dokumen']]]);
on('keys',()=>modal('Pintasan papan tombol',keyFacts(),closeBtn('Tutup')));
on('profile',()=>go('#akun'));
on('leave',()=>confirmAction('Keluar dari aplikasi?','Anda perlu masuk kembali untuk melanjutkan.','Keluar',()=>Bridge.logout()));
let unreadOnly=load('personal:unread',false);
function notifications(){
 const b=$('.top [data-pop=lonceng]'),all=ctrl.notes,un=all.filter(x=>!x.readAt),visible=unreadOnly?un:all;
 const today=datestring(),yesterday=new Date(Date.parse(today)-864e5).toISOString().slice(0,10);
 const groups=new Map(['Hari ini','Kemarin','Sebelumnya','Kondisi aktif'].map(k=>[k,[]]));
 for(const n of visible){
  const at=n.timestamp??n.at,ms=typeof at==='number'?at:typeof at==='string'&&/^\d{4}-\d\d-\d\dT/.test(at)?Date.parse(at):NaN;
  const dated=Number.isFinite(ms)&&ms>0&&ms<=Date.now(),day=dated?new Date(ms+7*36e5).toISOString().slice(0,10):null;
  const ago=Date.now()-ms,when=dated?(day!==today?new Date(ms).toLocaleString('id-ID',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Jakarta'}):ago<60000?'Baru saja':ago<36e5?Math.floor(ago/60000)+' menit lalu':Math.floor(ago/36e5)+' jam lalu'):'';
  const key=!day?'Kondisi aktif':day===today?'Hari ini':day===yesterday?'Kemarin':'Sebelumnya';
  groups.get(key).push(h`<li class="${n.readAt?'':'new'}" data-key="${n.id}"><a href="${n.href}" data-id="${n.id}" data-act="notif"><span class="ntf-i">${icon(n.icon||'bell')}</span>
   <span class="grow"><b>${U.text(n.title||n.text,'note')}</b><small>${n.sub?U.text(n.sub,'sub'):''}${when?h`<time datetime="${new Date(ms).toISOString()}">${when}</time>`:''}</small></span>${n.readAt?'':h`<span class="sr">Belum dibaca</span>`}</a>
   ${n.readAt?'':IB('check','Tandai dibaca','read-one',{small:true,data:{id:n.id}})}</li>`);
 }
 pop(b,h`<div class="pop-h ntf-h"><h2 class="grow">Pemberitahuan</h2>${un.length?B('Tandai semua dibaca','read-all',null,'t',{small:true}):''}</div>
  ${all.length?h`<div class="ntf-t">${segment([['all','Semua'],['new','Belum dibaca'+(un.length?' ('+un.length+')':'')]],unreadOnly?'new':'all','read-tab')}</div>`:''}
  <div class="pop-b ntf-b" tabindex="-1">${visible.length?[...groups].filter(([,rows])=>rows.length).map(([g,rows])=>h`<section data-key="${g}"><h3>${g}</h3><ul class="ntf">${rows}</ul></section>`):all.length?empty('Semua sudah dibaca','',null,'check'):empty('Belum ada pemberitahuan','',null,'bell')}</div>
  <div class="pop-f">${B('Atur pemberitahuan','#akun/pemberitahuan','settings','t',{small:true})}</div>`,{align:'end',width:406,title:'Pemberitahuan'})
}
openWith('lonceng',()=>{unreadOnly=load('personal:unread',false);notifications()});on('read-tab',(b,d)=>{unreadOnly=d.id==='new';notifications()});
on('read-all',()=>{markRead(ctrl.notes);notifications()});on('read-one',(b,d)=>{markRead([{id:d.id}]);notifications()});
on('notif',(b,d)=>{markRead([{id:d.id}]);go(b.getAttribute('href'))});
let tipTimer;
function hideTip(){clearTimeout(tipTimer);const t=$('#tip');if(t.matches(':popover-open'))t.hidePopover()}
function hint(b){
 hideTip();const text=b?.dataset.tip;if(!text||!b.isConnected)return;
 tipTimer=setTimeout(()=>{if(!b.isConnected)return;const t=$('#tip');t.textContent=text;t.showPopover();const r=b.getBoundingClientRect(),right=b.dataset.tipSide==='right';t.style.left=Math.max(6,Math.min(innerWidth-t.offsetWidth-6,right?r.right+8:r.left+(r.width-t.offsetWidth)/2))+'px';t.style.top=Math.max(6,Math.min(innerHeight-t.offsetHeight-6,right?r.top:r.top>t.offsetHeight+10?r.top-t.offsetHeight-7:r.bottom+6))+'px'},530)
}
