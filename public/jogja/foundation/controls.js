"use strict";

// Form feedback uses the native .fld/.err pair. Keep browser validation and return focus once.
const fieldIssues=new WeakMap(), firstIssues=new WeakSet();
function clearField(el){
 const issue=fieldIssues.get(el);if(!issue)return;
 const {msg,node,original}=issue;
 const remaining=(node.getAttribute('aria-describedby')||'').split(/\s+/).filter(x=>x&&x!==msg.id);
 if(remaining.length)node.setAttribute('aria-describedby',remaining.join(' '));else node.removeAttribute('aria-describedby');
 if(original!=null)node.setAttribute('aria-invalid',original);else node.removeAttribute('aria-invalid');
 msg.remove();fieldIssues.delete(el)
}
function markField(el,message,focus=true){
 if(!el?.isConnected)return message?warn(message):false;
 clearField(el);if(!message)return false;
 const node=el.closest('.v3-day')?.querySelector('button')||el,host=el.closest('.fld,.v3-day,.v3-attach,.checkline');
 const msg=document.createElement('div');msg.className='err v3-issue';msg.id='err-'+unique();msg.setAttribute('role','alert');
 msg.textContent=message;
 if(host)host.append(msg);else el.after(msg);
 fieldIssues.set(el,{msg,node,original:node.getAttribute('aria-invalid')});
 node.setAttribute('aria-invalid','true');node.setAttribute('aria-describedby',[(node.getAttribute('aria-describedby')||''),msg.id].filter(Boolean).join(' '));
 if(focus){
  for(let d=node.closest('details');d;d=d.parentElement?.closest('details'))d.open=true;
  node.focus({preventScroll:true});
  (host||node).scrollIntoView({block:'nearest',inline:'nearest'});
 }
 return false
}
function requiredMessage(el){
 const v=el.validity;
 if(v.valueMissing)return el.matches('select,[type=file],[type=checkbox],[type=radio]')?'Pilih satu untuk melanjutkan.':'Lengkapi isian ini.';
 if(v.typeMismatch&&el.type==='email')return 'Gunakan alamat email yang lengkap.';
 if(v.badInput)return el.type==='date'?'Periksa tanggal yang dimasukkan.':'Masukkan angka yang valid.';
 if(v.rangeOverflow||v.rangeUnderflow){
  const end=v.rangeOverflow?el.max:el.min;
  return (v.rangeOverflow?'Batas maksimum ':'Batas minimum ')+(el.type==='date'?dateID(end):end)+'.'
 }
 if(v.stepMismatch)return 'Periksa kelipatan angka yang digunakan.';
 if(v.tooShort)return 'Gunakan setidaknya '+el.minLength+' karakter.';
 return v.customError?el.validationMessage:'Periksa kembali format isian ini.'
}
document.addEventListener('invalid',e=>{
 const field=e.target;if(!field.form||!field.matches('input,textarea,select'))return;
 e.preventDefault();
 const form=field.form,first=!firstIssues.has(form);
 if(first){firstIssues.add(form);queueMicrotask(()=>firstIssues.delete(form))}
 markField(field,requiredMessage(field),first)
},true);
for(const ev of ['input','change'])document.addEventListener(ev,e=>clearField(e.target),true);

// Shared PALAPA field controls. The original form, name, policy, event handlers and validation stay authoritative.
(()=>{
 const dates=new WeakMap(),files=new WeakMap();
 const labelOf=(el,alt)=>el.getAttribute('aria-label')||el.labels?.[0]?.textContent?.trim()||alt;
 function dateField(el){
  if(dates.has(el)||el.closest('.v3-day')||el.disabled&&el.hidden)return;
  const wrap=document.createElement('span'),label=labelOf(el,'Tanggal'),button=document.createElement('button');
  wrap.className='v3-day';wrap.dataset.source=el.id;
  button.type='button';button.className='cb';button.dataset.pop='tanggal';
  button.setAttribute('aria-haspopup','dialog');button.setAttribute('aria-expanded','false');
  if(el.id==='report-as')el.required=true;
  button.id=el.id?'day-'+el.id:'day-'+unique();
  const oldLabel=el.labels?.[0];if(oldLabel?.htmlFor)oldLabel.htmlFor=button.id;
  el.before(wrap);wrap.append(button,el);
  el.tabIndex=-1;el.setAttribute('aria-hidden','true');
  const paint=()=>{
   const value=el.value;
   button.innerHTML=String(h`${icon('calendar')}<span class="v ${value?'':'nil'}">${value?Ranges.formatShort(value):el.placeholder||'Pilih tanggal'}</span>`);
   button.setAttribute('aria-label',label+': '+(value?Ranges.formatShort(value):el.placeholder||'Pilih tanggal')+(el.required?', wajib':''));

   button.disabled=!!(el.disabled||el.readOnly);
   wrap.hidden=el.hidden;Languages.apply(button)
  };
  dates.set(el,paint);
  el.addEventListener('focus',()=>button.focus({preventScroll:true}));
  el.addEventListener('input',paint);el.addEventListener('change',paint);
  const descriptor=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value');
  if(descriptor&&!Object.hasOwn(el,'value'))Object.defineProperty(el,'value',{get:descriptor.get,configurable:true,set(value){descriptor.set.call(el,value);paint()}});
  paint()
 }
 function fileField(el){
  if(files.has(el)||el.closest('.v3-custom-file,.drop,.v3-attach,label')||el.hidden)return;
  const label=labelOf(el,'Berkas'),wrap=document.createElement('div'),drop=document.createElement('div');
  const accepted=el.accept.split(',').map(v=>v.trim().toLowerCase()).filter(Boolean);
  const imageOnly=accepted.length&&accepted.every(v=>v.startsWith('image/')),imageLimit=el.name==='upload'?2097152:8000000;
  const doc=accepted.some(t=>t.includes('pdf')),sheet=accepted.includes('.xlsx'),camera=el.hasAttribute('capture');
  const format=accepted.map(x=>x.replace(/^image\/|^\./g,'').replace('jpeg','jpg').replace('*','gambar').toUpperCase()).filter((x,i,a)=>x&&a.indexOf(x)===i).join(', ');
  // ImportFile inspects workbook content and the ZIP directory before accepting a preview.
  const workbook=sheet&&el.hasAttribute('data-workbook');
  const prepared=doc&&el.matches('#upl-copy[data-prepare-upload]');
  const limits=prepared?'PDF hingga 10 MB · foto hingga 50 MB diperkecil menjadi paling besar 10 MB':workbook?'hingga 5 MB':sheet?'hingga 2 MB':doc?'PDF hingga 1,2 MB · gambar hingga 8 MB':imageOnly?'hingga '+(imageLimit===2097152?'2':'8')+' MB':'';
  const hint=[format,limits].filter(Boolean).join(' · '),guidance='file-'+unique();
  wrap.className='v3-attach';
  drop.className='drop'+(camera?' slim':'');
  drop.innerHTML=String(h`${icon(camera?'camera':'upload')}<span><b>${camera?'Ambil foto':'Pilih berkas'}</b>${camera?'':' atau letakkan di sini'}</span><span class="muted small" id="${guidance}">${hint}</span>`);
  el.before(wrap);wrap.append(drop);drop.append(el);
  el.classList.remove('in');
  el.setAttribute('aria-describedby',guidance);
  if(!el.hasAttribute('aria-label'))el.setAttribute('aria-label',label);
  const row=document.createElement('div');
  row.className='filer';row.setAttribute('aria-live','polite');
  wrap.append(row);let previous=null;
  const setFile=f=>{
   const data=new DataTransfer();if(f)data.items.add(f);el.files=data.files
  };
  function draw(){
   const f=el.files[0];row.hidden=!f;
   row.innerHTML=f?String(h`${icon('file')}<div class="grow"><b dir="auto">${f.name}</b><div class="muted small">${fmt(Math.ceil(f.size/1024))} KB</div></div>
    ${IB('x','Lepas berkas','v3-remove-file',{small:true})}`):'';
   $('b',drop).textContent=f?'Ganti berkas':camera?'Ambil foto':'Pilih berkas';
   Languages.apply(wrap)
  }
  function problem(f){
   if(!f)return '';
   // The project attachment handler validates the file and compresses photographs before submission.
   if(prepared)return '';
   if(workbook)return f.size>5*1024*1024?'Ukuran file melebihi 5 MB. Bagi data menjadi beberapa file.':'';
   const ok=!accepted.length||accepted.some(t=>t.startsWith('.')?f.name.toLowerCase().endsWith(t):t.endsWith('/*')?f.type.startsWith(t.slice(0,-1)):f.type===t);
   if(!ok||f.size===0||doc&&(f.type==='application/pdf'?f.size>1200000:f.size>8000000)||imageOnly&&f.size>imageLimit)
    return 'Berkas tidak sesuai. '+hint;
   return ''
  }
  const change=()=>{
   el.dispatchEvent(new Event('input',{bubbles:true}));
   el.dispatchEvent(new Event('change',{bubbles:true}))
  };
  files.set(el,{draw,remove:()=>{setFile(null);change();el.focus()}});
  // Do not forward an invalid replacement to a consumer that would attach it on change.
  el.addEventListener('change',ev=>{
   const f=el.files[0],why=problem(f);
   if(why){ev.stopImmediatePropagation();setFile(previous);draw();markField(el,why);return}
   previous=f||null;draw()
  },true);
  for(const name of ['dragenter','dragover'])drop.addEventListener(name,ev=>{
   ev.preventDefault();if(el.disabled)return;drop.classList.add('over');
   if(ev.dataTransfer)ev.dataTransfer.dropEffect='copy'
  });
  drop.addEventListener('dragleave',ev=>{if(!drop.contains(ev.relatedTarget))drop.classList.remove('over')});
  drop.addEventListener('drop',ev=>{
   ev.preventDefault();ev.stopPropagation();drop.classList.remove('over');
   if(el.disabled)return;
   const list=ev.dataTransfer?.files;
   if(list?.length!==1)return markField(el,'Letakkan satu berkas.');
   setFile(list[0]);change()
  });
  draw()
 }
 on('v3-remove-file',b=>files.get($('input',b.closest('.v3-attach')))?.remove());
 document.addEventListener('reset',ev=>queueMicrotask(()=>{
  for(const el of $$('input',ev.target)){clearField(el);dates.get(el)?.();files.get(el)?.draw()}
 }));
 const query='input[type=date],input[type=file]';
 function upgrade(el){
  const nodes=el.matches(query)?[el]:el.querySelectorAll(query);
  for(const field of nodes)if(field.type==='date')dateField(field);else fileField(field)
 }
 const observer=new MutationObserver(changes=>{
  for(const record of changes){
   if(record.type==='attributes'){dates.get(record.target)?.();continue}
   for(const n of record.addedNodes)if(n.nodeType===1&&n.isConnected)upgrade(n)
  }
 });
 observer.observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:['disabled','readonly','hidden','value']});
 upgrade(document.body)
})();

// Owner-only setup pages share a leave confirmation with the existing product router.
AppData.guardDesign=(to,next)=>{
 const draft=AppData.designDraft;
 if(!draft)return false;
 if(draft.route!==route||!draft.dirty){AppData.designDraft=null;return false}
 if(to==='#'+draft.route)return false;
 confirmAction('Buang perubahan?','Isian yang belum disimpan akan hilang.','Buang perubahan',()=>{
  draft.dirty=false;AppData.designDraft=null;draft.discard?.();next()
 },true,'Tetap di sini');
 return true
};
window.addEventListener('beforeunload',ev=>{
 if(AppData.designDraft?.dirty&&AppData.designDraft.route===route){ev.preventDefault();ev.returnValue=''}
});
