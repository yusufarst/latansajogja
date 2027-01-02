'use strict';
// The native language engine reads these names before it starts. Only the language choice persists.
const root=document.documentElement, isK=root.dataset.product==='kasir';
const baseKey='latansa.html.v3.'+root.dataset.product+'.';
const brand='Latansa Jogja',user={name:''};
document.addEventListener('DOMContentLoaded',()=>{
 const U=window.NativeUI,L=window.Languages,{h,at}=U;
 const $=(sel,scope=document)=>scope.querySelector(sel);
 const app=$('#app'), cfg=JSON.parse($('meta[name=access-state]').content), csrf=$('meta[name=csrf-token]').content;
const B=(label,action,ic,kind='',cfg={})=>U.btn(label,{...action?.startsWith('#')?{href:action}:{act:action||null},icon:ic||null,kind,...cfg});
const IB=(ic,title,action,cfg={})=>U.iconBtn(ic,title,{face:'utility',...action?.startsWith('#')?{href:action}:{act:action||null},...cfg});
const closeBtn=(label='Batal')=>B(label,'dlg-x'), send=(label,icon,kind='p',id='')=>B(label,null,icon,kind,{type:'submit',data:{action:id||null}});
const opt=(items,val)=>items.map(v=>{const [k,t]=Array.isArray(v)?v:[v,v];return h`<option value="${k}"${at({selected:String(k)===String(val)})}>${t}</option>`});
function field(id,label,value='',o={}){
 const attr=at({id:'f-'+id,name:id,class:o.options?'sel':'in',required:!!o.required,disabled:!!o.disabled,readonly:!!o.readonly,autocomplete:o.auto||'off','aria-label':label,placeholder:o.ph,step:o.step,min:o.min,max:o.max,maxlength:o.limit===null?null:(o.limit??(o.area?1200:180)),inputmode:o.mode,'data-field':id});
 return h`<div class="fld ${o.full?'full':''}"><label class="flab" for="f-${id}"><span>${label}</span>${o.optional?h`<span class="muted small">opsional</span>`:''}${o.from?h`<span class="push muted small">${o.from}</span>`:''}</label>${o.type==='password'?h`<div class="affix"><input${attr} type="password" value="${value}">${o.type==='password'?U.iconBtn('eye','Tampilkan kata sandi',{act:'reveal',controls:'f-'+id,pressed:false,data:{action:actions?.[cfg.view==='auth/login'?'login':cfg.view==='auth/confirm-password'?'confirm':'reset']}}):''}</div>`:o.options?h`<select${attr}>${opt(o.options,value)}</select>`:o.area?h`<textarea${attr} rows="${o.rows||3}">${value}</textarea>`:h`<input${attr} type="${o.type||'text'}" value="${value}">`}${o.note?h`<small class="muted">${o.note}</small>`:''}</div>`
}
 const original=new WeakMap(),skip='[translate="no"],.a4,svg,style,script,textarea,kbd,code,.paper,.printed-slip,.struk,.receipt,.ticket,.slip,.thermal,.auth-v .art,.pj,.pt-b,.me .clip:first-child,.num.amt,option:not([value]),[contenteditable=true]';
 const attrs=['aria-label','placeholder','title','data-tip','data-l','alt'];
 function renderText(node,key){
  let a=original.get(node);const raw=key?node.getAttribute(key):node.data;
  if(!raw?.trim())return;
  if(!a&&L.now==='id')return;
  if(!a)original.set(node,a=new Map());
  const prev=a.get(key);if(raw===prev?.shown&&L.now===prev.lang)return;
  const source=raw===prev?.shown?prev.source:raw;
  let shown=L.text(source);
  if(L.now==='en'&&source.trim()==='Masuk'&&!node.parentElement.closest('.auth'))shown=source.replace('Masuk','Incoming');
  if(shown!==raw){if(key)node.setAttribute(key,shown);else node.data=shown}
  a.set(key,{source,shown,lang:L.now})
 }
 const touch=n=>{if(n.nodeType===3)renderText(n,'');else if(n.nodeType===1)for(const a of attrs)if(n.hasAttribute(a))renderText(n,a)};
 L.apply=function(root,reverse=false){
  if(!root||!reverse&&L.now==='id'||(root.nodeType===3?root.parentElement:root)?.closest?.(skip))return;
  const F=NodeFilter,tw=document.createTreeWalker(root,F.SHOW_ELEMENT|F.SHOW_TEXT,{acceptNode:n=>n.nodeType===1&&n.matches(skip)?F.FILTER_REJECT:F.FILTER_ACCEPT});
  touch(root);for(let n=tw.nextNode();n;n=tw.nextNode())touch(n)
 };
 L.options=by=>h`<div class="segc" role="group" translate="no"${at(by?{'aria-labelledby':by}:{'aria-label':'Bahasa / Language'})}>${L.LIST.map(x=>h`<button type="button" data-act="lang" data-v="${x.id}" lang="${x.id}" aria-label="${x.name}" aria-pressed="${String(L.now===x.id)}">${by?x.short:x.name}</button>`)}</div>`;
 L.add('en',{
  "Masuk": "Sign in",
  "Email": "Email",
  "Kata sandi": "Password",
  "Tampilkan kata sandi": "Show password",
  "Sembunyikan kata sandi": "Hide password",
  "Jika lupa kata sandi, hubungi Owner.": "If you forgot your password, contact the Owner.",
  "Kode dari aplikasi autentikator": "Authenticator code",
  "Kode autentikator": "Authenticator code",
  "Pakai kode pemulihan": "Use recovery code",
  "Verifikasi dua langkah": "Two-step verification",
  "Pakai kode dari aplikasi": "Use authenticator code",
  "Masukkan satu kode pemulihan yang belum digunakan.": "Enter an unused recovery code.",
  "Masukkan kode enam digit dari aplikasi autentikator.": "Enter the six-digit code from your authenticator app.",
  "Kode pemulihan": "Recovery code",
  "Verifikasi": "Verify",
  "Kembali": "Back",
  "Buat kata sandi baru": "Set a new password",
  "Kata sandi baru": "New password",
  "Ulangi kata sandi baru": "Repeat new password",
  "Konfirmasi kata sandi": "Confirm password",
  "Masukkan kata sandi Anda sekali lagi untuk melanjutkan.": "Enter your password again to continue.",
  "Konfirmasi": "Confirm",
  "Simpan kata sandi": "Save password",
  "Ganti kata sandi sementara sebelum melanjutkan.": "Replace your temporary password to continue.",
  "Ingat saya di perangkat ini": "Remember me on this device",
  "Keluar": "Sign out",
  "Permintaan gagal. Periksa koneksi dan coba lagi.": "Request failed. Check your connection and try again.",
  "Silakan konfirmasi kembali akun Anda.": "Confirm your account again.",
  "Kode tidak valid.": "Invalid code.",
  "Terlalu banyak percobaan. Coba lagi nanti.": "Too many attempts. Please try again later.",
  "Lihat kode pemulihan": "View recovery codes",
  "Buat ulang kode pemulihan": "Regenerate recovery codes",
  "Nonaktifkan verifikasi dua langkah": "Disable two-step verification",
  "Lanjutkan pengaturan": "Continue setup",
  "Aktifkan verifikasi dua langkah": "Enable two-step verification",
  "Verifikasi dua langkah aktif.": "Two-step verification is enabled.",
  "Owner wajib mengaktifkan verifikasi dua langkah.": "The Owner must enable two-step verification.",
  "Tambahkan perlindungan akun dengan aplikasi autentikator.": "Protect your account with an authenticator app.",
  "Simpan kode ini di tempat aman. Setiap kode hanya dapat dipakai sekali.": "Keep these codes in a safe place. Each code can only be used once.",
  "Sembunyikan kode": "Hide codes",
  "Buat ulang kode pemulihan?": "Regenerate recovery codes?",
  "Semua kode lama akan berhenti berlaku.": "All previous codes will expire.",
  "Buat ulang": "Regenerate",
  "Nonaktifkan verifikasi dua langkah?": "Disable two-step verification?",
  "Anda akan masuk hanya dengan kata sandi.": "You will sign in with only a password.",
  "Nonaktifkan": "Disable",
  "Pindai kode QR dengan aplikasi autentikator.": "Scan the QR code with an authenticator app.",
  "Kode QR verifikasi": "Verification QR code",
  "Tampilkan kunci pengaturan": "Show setup key",
  "Batal": "Cancel",
  "Tutup": "Close",
  "Email atau kata sandi salah.": "Invalid email or password.",
  "Akun nonaktif. Hubungi Owner.": "Inactive account. Contact the Owner.",
  "Konfirmasi kata sandi tidak cocok.": "Passwords do not match.",
  "Gunakan 10–255 karakter.": "Use 10–255 characters.",
  "Proyek dan dokumen pemasok": "Projects and supplier documents"
});
 L.use(L.device());
 const actions={"login": "A-AUTH-01", "verify": "A-AUTH-02", "reset": "A-AUTH-04", "confirm": "A-AUTH-01", "out": "A-AUTH-03", "on": "A-AUTH-06", "off": "A-AUTH-07", "codes": "A-AUTH-09"};
 const logout=h`<form action="/logout" method="post"><input type="hidden" name="_token" value="${csrf}">${send('Keluar',null,'',actions.out)}</form>`;
 const tags='Proyek dan dokumen pemasok';
 const requestError='Permintaan gagal. Periksa koneksi dan coba lagi.';
 const recoverLabel='Pakai kode pemulihan';
 const credential=(label='Kata sandi',id='password',fresh=false)=>field(id,label,'',{type:'password',required:true,limit:fresh?255:null,auto:fresh?'new-password':'current-password'});
 const code=()=>field('code','Kode autentikator','',{required:true,limit:6,mode:'numeric',auto:'one-time-code'});
 function translate(){
  L.apply(app,true);
  for(const b of app.querySelectorAll('[data-act=lang]'))b.setAttribute('aria-pressed',String(b.dataset.v===L.now));
  document.title=(app.querySelector('h1')?.textContent||'')+' · '+brand;
 }
 function access(title,desc,form,note=''){
  const art=U.documentFan(isK);
  app.innerHTML=String(U.access(title,desc,form,brand,tags,art,h`${note?h`<p class="muted small">${note}</p>`:''}<div>${L.options()}</div>`));
  translate();
  $('#entry input:not([type=hidden])')?.focus({preventScroll:true});
 }
 const err=h`<div class="err" role="alert"${at({hidden:!cfg.error})}>${cfg.error}</div>`;
 function tell(text){
  const line=$('.err',app);
  if(line){line.hidden=false;line.textContent=L.text(text)}
 }
 function showForm(title,desc,contents,label,id,action,change=false,canExit=false,note=''){
  const form=h`<form id="entry" class="stack" method="post" action="${action}" data-action="${id}">
   <input type="hidden" name="_token" value="${csrf}">${change?h`<input type="hidden" name="_method" value="PUT">`:''}
   ${contents}${err}${send(label,null,'p',id)}
  </form>${canExit?logout:''}`;
  access(title,desc,form,note);
  const node=$('#entry'),submit=$('[type=submit]',node);
  const ready=()=>{submit.disabled=Array.from(node.querySelectorAll('input[required]')).some(n=>!n.value)
    || (!!node.elements.code&&!/^[0-9]{6}$/.test(node.elements.code.value))};
  node.addEventListener('input',ready);
  node.addEventListener('change',ready);
  ready();
  node.addEventListener('submit',e=>{
   if(node.dataset.busy){e.preventDefault();return}
   node.dataset.busy='1';submit.disabled=true;
  });
  window.addEventListener('pageshow',()=>{delete node.dataset.busy;ready()},{once:true});
 }
 function challenge(recovery=false){
  const label=recovery?'Pakai kode dari aplikasi':recoverLabel;
  showForm('Verifikasi dua langkah',recovery?'Masukkan satu kode pemulihan yang belum digunakan.':'Masukkan kode enam digit dari aplikasi autentikator.',
   h`${recovery?field('recovery_code','Kode pemulihan','',{required:true,limit:80}):code()}${B(label,'recover')}${B('Kembali','#masuk')}`,
   'Verifikasi',actions.verify,'/two-factor-challenge');
  $('a[href="#masuk"]').href='/login';
  $('[data-act=recover]').onclick=()=>challenge(!recovery);
 }
 function login(){
  showForm('Masuk',brand,h`${field('email','Email',cfg.previousEmail,{type:'email',required:true,auto:'username',limit:254})}${credential()}`,
   'Masuk',actions.login,'/login',false,false,'Jika lupa kata sandi, hubungi Owner.');
 }
 function confirmPassword(){
  showForm('Konfirmasi kata sandi','Masukkan kata sandi Anda sekali lagi untuk melanjutkan.',credential(),'Konfirmasi',actions.confirm,'/user/confirm-password',false,true);
 }
 function changePassword(){
  showForm('Buat kata sandi baru','Ganti kata sandi sementara sebelum melanjutkan.',h`${credential('Kata sandi baru','password',true)}${credential('Ulangi kata sandi baru','password_confirmation',true)}`,
   'Simpan kata sandi',actions.reset,'/account/password/new',true,true,'Gunakan 10–255 karakter.');
 }

 // Fortify authorizes every operation, including recovery and mandatory enrollment.
 async function request(method,path,body=null){
  const response=await fetch(path,{method,credentials:'same-origin',cache:'no-store',redirect:'error',
   headers:{'Accept':'application/json','X-CSRF-TOKEN':csrf,'Content-Type':'application/json'},
   body:body?JSON.stringify(body):undefined});
  if([401,419,423].includes(response.status)){
   location.assign('/settings/two-factor');
   throw Error('Silakan konfirmasi kembali akun Anda.');
  }
  const result=response.status===204?null:await response.json();
  if(!response.ok)throw Error(response.status===422?'Kode tidak valid.':response.status===429?'Terlalu banyak percobaan. Coba lagi nanti.':requestError);
  return result;
 }
 const endpoint='/user/two-factor-authentication', codesPath='/user/two-factor-recovery-codes';
 async function secured(fn){
  if(app.hasAttribute('aria-busy'))return;
  app.setAttribute('aria-busy','true');
  const previous=$('.err',app);
  if(previous)previous.hidden=true;
  try{await fn()}catch(ex){tell(ex instanceof TypeError||ex instanceof SyntaxError?requestError:ex.message)}
  finally{app.removeAttribute('aria-busy')}
 }
 function closeDialog(el){el.close();el.remove()}
 const mobile=()=>matchMedia('(max-width:760px)').matches;
function modal(title,body,foot='',submit=null,options={}){
 const el=document.createElement('dialog');el.className='dlg '+(options.cls||'');el.style.setProperty('--w',(options.width||520)+'px');el.setAttribute('aria-label',title);el.setAttribute('closedby','closerequest');el._after=options.after;el._guard=options.guard;
 const inside=h`${options.bare?'':h`<header class="dlg-h"><div class="grow"><div class="dlg-t"><h2 tabindex="-1">${title}</h2>${options.titleExtra||""}</div>${options.text?h`<p>${options.text}</p>`:''}</div>${IB('x','Tutup','dlg-x')}</header>`}<div class="${options.bare?'':'dlg-b'}">${body}<div class="err" data-error role="alert" hidden></div></div>${foot?h`<footer class="dlg-f">${foot}</footer>`:''}`;
 el.innerHTML=String(submit?h`<form class="dw" autocomplete="off">${inside}</form>`:h`<div class="dw">${inside}</div>`);
 el.addEventListener('cancel',ev=>{ev.preventDefault();closeDialog(el)});
 el.addEventListener('input',()=>{el._changed=true;const msg=$('[data-error]',el);if(msg)msg.hidden=true});
 el.addEventListener('pointerdown',ev=>{if(ev.target===el){const r=el.getBoundingClientRect();if(ev.clientX<r.left||ev.clientX>r.right||ev.clientY<r.top||ev.clientY>r.bottom)closeDialog(el)}});
 if(submit)$('form',el).onsubmit=e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));submit(data,el,e)};
 Languages.apply(el);document.body.append(el);el.querySelectorAll('[data-act=dlg-x]').forEach(b=>b.onclick=()=>closeDialog(el));el.showModal();
 if(options.anchor&&innerWidth>640)U.place(el,options.anchor,'start');
 const first=$('[autofocus]:not(:disabled)',el)||$('input:not([type=hidden]):not([disabled]),textarea',el);if(!mobile()||first?.hasAttribute('autofocus'))first?.focus({preventScroll:true});
 return el
}
function confirmAction(title,body,label,fn,danger=false,cancel='Batal'){
 const el=modal(title,body,h`${closeBtn(cancel)}${send(label,null,danger?'dp':'p')}`,(_,d)=>{closeDialog(d,true);fn()},{width:446});return el
}
 function security(){
  const activated=cfg.enabled;
  const contents=h`<div class="stack" id="security">
   ${activated?h`<div class="stack" data-list hidden translate="no"></div>
    ${B('Lihat kode pemulihan','codes','key','',{data:{action:actions.codes}})}
    ${B('Buat ulang kode pemulihan','replace',null,'',{data:{action:actions.codes}})}
    ${cfg.required?'':B('Nonaktifkan verifikasi dua langkah','disable',null,'d',{data:{action:actions.off}})}`:
    B(cfg.pending?'Lanjutkan pengaturan':'Aktifkan verifikasi dua langkah','activate',null,'p',{data:{action:actions.on}})}
   ${err}${activated||!cfg.required?U.btn('Kembali',{href:'/dashboard',kind:activated?'p':''}):''}
  </div>${logout}`;
  access('Verifikasi dua langkah',activated?'Verifikasi dua langkah aktif.':cfg.required?'Owner wajib mengaktifkan verifikasi dua langkah.':'Tambahkan perlindungan akun dengan aplikasi autentikator.',contents);
  const area=$('#security');
  const showCodes=async()=>{
   const codes=await request('GET',codesPath);
   if(!Array.isArray(codes))throw Error(requestError);
   const list=$('[data-list]');
   list.innerHTML=String(h`<p class="muted">${L.text('Simpan kode ini di tempat aman. Setiap kode hanya dapat dipakai sekali.')}</p>${codes.map(value=>h`<code>${value}</code>`)}`);
   list.hidden=false;
   $('[data-act=codes] span').textContent=L.text('Sembunyikan kode');
  };
  area.onclick=e=>{
   const button=e.target.closest('[data-act]');
   if(!button||app.hasAttribute('aria-busy'))return;
   switch(button.dataset.act){
    case 'activate':secured(setup);break;
    case 'codes':{
     const list=$('[data-list]');
     if(!list.hidden){
      list.replaceChildren();list.hidden=true;
      $('span',button).textContent=L.text('Lihat kode pemulihan');
     }else secured(showCodes);
     break;
    }
    case 'replace':confirmAction('Buat ulang kode pemulihan?','Semua kode lama akan berhenti berlaku.','Buat ulang',()=>secured(async()=>{
     await request('POST',codesPath);$('[data-list]').replaceChildren();await showCodes();
    }),true);break;
    case 'disable':if(!cfg.required)confirmAction('Nonaktifkan verifikasi dua langkah?','Anda akan masuk hanya dengan kata sandi.','Nonaktifkan',()=>secured(async()=>{
     await request('DELETE',endpoint);cfg.enabled=false;cfg.pending=false;security();
    }),true);break;
   }
  };
  async function setup(){
   if(!cfg.pending){await request('POST',endpoint);cfg.pending=true}
   const qr=await request('GET','/user/two-factor-qr-code');
   if(!qr?.svg)throw Error(requestError);
   const data='data:image/svg+xml;charset=utf-8,'+encodeURIComponent(qr.svg);
   area.innerHTML=String(h`<form id="entry" class="stack" autocomplete="off" data-action="${actions.on}">
    <p class="muted">Pindai kode QR dengan aplikasi autentikator.</p>
    <img alt="Kode QR verifikasi" width="192" height="192" src="${data}">
    ${B('Tampilkan kunci pengaturan','manual')}<code translate="no" hidden id="setup-key"></code>
    ${code()}${err}${send('Verifikasi',null,'p',actions.on)}
   </form>`);
   translate();
   $('#entry').onsubmit=e=>{
    e.preventDefault();
    const value=e.target.elements.code.value.trim();
    if(!/^\d{6}$/.test(value)){tell('Kode tidak valid.');return}
    secured(async()=>{
     await request('POST','/user/confirmed-two-factor-authentication',{code:value});
     cfg.enabled=true;cfg.pending=false;security();
     $('[data-act=codes]').focus();
    })
   };
   $('[data-act=manual]').onclick=()=>secured(async()=>{
    const key=await request('GET','/user/two-factor-secret-key');
    if(!key?.secretKey)throw Error(requestError);
    const el=$('#setup-key');el.textContent=key.secretKey;el.hidden=false;$('[data-act=manual]').remove();
   });
  }
 }
 app.addEventListener('click',event=>{
  const b=event.target.closest('[data-act]');if(!b)return;
  if(b.dataset.act==='lang'){L.keep(L.use(b.dataset.v));translate();b.focus()}
  if(b.dataset.act==='reveal'){
   const input=document.getElementById(b.getAttribute('aria-controls'));
   const visible=input.type==='password';input.type=visible?'text':'password';
   const label=L.text(visible?'Sembunyikan kata sandi':'Tampilkan kata sandi');
   b.setAttribute('aria-label',label);b.setAttribute('data-tip',label);b.setAttribute('aria-pressed',String(visible));
   b.innerHTML=String(U.icon(visible?'eye-off':'eye'));
  }
 });
 window.addEventListener('pagehide',()=>{
  for(const n of app.querySelectorAll('input:not([name=email]):not([type=hidden]):not([type=checkbox])'))n.value='';
  if(cfg.view==='settings/two-factor')app.replaceChildren();
 });
 window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
 switch(cfg.view){
  case 'auth/login':login();break;
  case 'auth/two-factor-challenge':challenge();break;
  case 'auth/confirm-password':confirmPassword();break;
  case 'auth/new-password':changePassword();break;
  case 'settings/two-factor':security();break;
 }
});
