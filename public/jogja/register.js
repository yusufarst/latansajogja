'use strict';
(()=>{
 const D=Docs,J=AppData.project,{form,end,body,button,option,numeric}=Tools;
 const filters=[['daftar','Nomor terbit'],['masuk','Referensi masuk'],...isOwner?[['deret','Deret nomor']]:[]];
 const title='Register nomor';
 let keyword='',type='',edition='all';
 const available=()=>D.entries();
 const getIncoming=(p)=>[...Object.entries(p.proofs).filter(([k,x])=>!p.files?.some(t=>t.id===x.id)).map(([k,x])=>({...x,key:k})),...(p.files||[]).filter(x=>x.key!=='PO')];
 function sources(p){
  const rows=getIncoming(p).filter(x=>x.no);
  if(p.order&&!rows.some(r=>r.no===p.order))rows.push({no:p.order,kind:'Pesanan klien',from:p.buyer,date:p.createdAt||p.date});
  return rows.map(t=>({...t,p}))
 }
 function incoming(rows){
  return tbl(rows,[col('Nomor asal',x=>x.no,{head:true,sub:x=>x.kind||J.titles[x.key]}),col('Dari',x=>x.from),col('Proyek',x=>x.p.name,{p:2}),col('Diterima',x=>dateID(x.date))],{href:x=>J.url(x.p,'berkas'),caption:'Referensi masuk',empty:empty('Belum ada referensi','Nomor dari luar disimpan terpisah dari deret perusahaan.')})
 }
 AppData.incomingList=p=>card('Referensi klien',incoming(sources(p)),{flush:true,acts:!LJ.ro(p)?B('Catat pesanan',J.url(p,'dok/ORDER'),'file','t',{small:true}):''});
 const currentRow=x=>!x.voided&&!x.old;
 function draw(intake){
  const hits=x=>norm(x).includes(norm(keyword));
  if(intake)return incoming(J.projects().flatMap(sources).filter(x=>Ranges.within('inbox',x.date)&&hits([x.no,x.p.name,x.kind,x.from].join(' '))));
  const rows=available().filter(x=>Ranges.within('assigned',x.date)&&(!type||x.k===type)&&hits([x.number,x.p.name,x.title,x.k].join(' '))&&(edition==='all'||(edition==='current'?currentRow(x):edition==='old'?x.old:!!x.voided))).sort((x,y)=>y.date.localeCompare(x.date)||y.rev-x.rev);
  return tbl(rows,[col('Nomor',x=>x.number,{head:true,sub:x=>x.title+' · v'+x.rev+(x.attachmentCount?' · '+x.attachmentCount+' lampiran':'')}),col('Proyek',x=>x.p.name),col('Tanggal',x=>dateID(x.date),{p:2}),col('Status',x=>x.voided?st('Dibatalkan','bad'):x.old?st('Diganti','netral'):st('Terbit','ok'),{stat:true}),col('',x=>button('Lihat','num-open',x.p.id+':'+x.k+':'+x.index,'eye'),{acts:true,w:'119px'})],{caption:title,empty:empty('Tidak ada nomor','Ubah filter atau terbitkan dokumen dari dalam proyek.',B('Daftar proyek','#proyek'),'hash')})
 }
 on('num-open',(_,{id})=>{
  const x=available().find(x=>x.p.id+':'+x.k+':'+x.index===id);if(!x)return;
  if(x.version&&(x.old||x.voided))return LJ.viewer(x.version,x.title+' · v'+x.rev);
  if(x.voided)return modal('Nomor dibatalkan',facts([['Nomor',x.number],['Alasan',x.voided]]),closeBtn('Tutup'));
  go(J.url(x.p,'dok/'+x.k))
 });
 function rules(){
  const o=D.library(),rows=[{key:'*',name:'Semua jenis tanpa deret khusus'},...D.list().filter(t=>t.key!=='LKW'&&o.series[t.key])];
  return body(card('Aturan yang berlaku',tbl(rows,[
   col('Cakupan',x=>x.name,{head:true,sub:x=>x.key==='*'?'Perusahaan':'Jenis dokumen'}),col('Format',x=>simpleFormat(D.series(x.key).format)),
   col('Awal',x=>D.series(x.key).first,{p:2}),col('Urutan',x=>D.series(x.key).cycle==='year'?'Per tahun':'Berkelanjutan'),col('',x=>button('Ubah','num-rule',x.key,'edit'),{acts:true,w:'108px'})
  ],{caption:'Deret '+J.org().name}),{flush:true,foot:'Lampiran Kuitansi mengikuti nomor Kuitansi induk. Nomor lama tetap tersimpan setelah revisi, pembatalan, dan perubahan format.'}),
   card('Periksa nomor',h`<form id="num-probe" class="stack-s"><div class="row-w">${field('candidate','Nomor yang akan diperiksa','',{required:true,limit:92,ph:'Nomor lengkap'})}${send('Periksa','search','t')}</div><div id="num-result" role="status"></div></form>`,{foot:'Diperiksa terhadap register yang dimuat. Nomor resmi ditetapkan saat dokumen diterbitkan.'}))
 }
 AppData.register('nomor',(part,key)=>{
  if(part==='atur')return editRule(key||'*');
  if(!part)part='daftar';if(!filters.some(x=>x[0]===part))return denied();
  const intake=part==='masuk',series=part==='deret';
  const acts=series?B('Atur deret','num-rule','plus','p'):isOwner?B('Atur deret','#nomor/deret','settings','t'):'';
  const header=head(title,{tabs:tabs(filters.map(([v,n])=>[v,n,null,'#nomor/'+v]),part,title),acts});
  const content=series?rules():bodyCard(h`<div id="num-list">${draw(intake)}</div>`,bar(h`${find('Cari nomor atau proyek','num-search',keyword)}${intake?'':pick('num-kind','Jenis dokumen',[['','Semua jenis'],...D.list().map(z=>[z.key,z.name])],type)}${intake?'':pick('num-status','Status',[['all','Semua status'],['current','Terbit'],['old','Diganti'],['void','Dibatalkan']],edition)}${Ranges.widget(intake?'inbox':'assigned')}`));
  return page(title,h`${header}${content}`,'nomor')
 });
 AppData.steps.push(()=>{
  if($('#num-search')){
   const refresh=()=>{$('#num-list').innerHTML=String(draw(path[1]==='masuk'))};
   $('#num-search').oninput=e=>{keyword=e.target.value;refresh()};
   if($('#num-kind'))$('#num-kind').onchange=e=>{type=e.target.value;refresh()};
   if($('#num-status'))$('#num-status').onchange=e=>{edition=e.target.value;refresh()}
  }
  if(isOwner&&$('#num-probe'))$('#num-probe').onsubmit=e=>{
   e.preventDefault();const dup=D.duplicate(e.target.elements.candidate.value,J.company);
   $('#num-result').innerHTML=String(dup?banner('warn','Nomor sudah digunakan','Nomor yang pernah terbit tidak dapat digunakan kembali.'):banner('info','Tidak ditemukan di register','Nomor baru hanya diambil saat penerbitan.'))
  }
 });
 // Native visual pattern editor, with supplier-specific tokens. Never reserve on preview.
 const names={usaha:'Kode usaha',jenis:'Kode dokumen',tahun:'Tahun',bulan:'Bulan',urut:'Urutan'};
 const seps=[['','–'],['/','/'],['-','-'],['.','.'],['_','_'],[' ','Spasi']];
 const tokens=/\{(usaha|jenis|tahun|bulan|urut)\}/g;
 const simpleFormat=v=>v.replace(tokens,(_,key)=>names[key]);
 const combination=()=>[['*','Perusahaan'],...D.list().filter(t=>t.key!=='LKW').map(t=>[t.key,t.name])];
 let draft=null;
 const defaultsFor=slot=>({...D.series(slot),slot});
 const active=()=>isOwner&&J.org().active!==false;
 function parts(s){
  const segments=[];let last=0;
  for(const m of s.matchAll(/([/._ \-]*)(?:\{(usaha|jenis|tahun|bulan|urut)\}|([A-Za-z0-9]+))/g)){
   if(m.index!==last)return null;
   segments.push({sep:m[1],type:m[2]?'token':'text',val:m[2]||m[3]});
   last+=m[0].length
  }
  const rest=s.slice(last);
  if(rest&&!/^[\/._ \-]+$/.test(rest))return null;
  if(rest)segments.push({sep:rest,type:'text',val:''});
  return segments
 }
 const encode=xs=>xs.map(s=>s.sep+(s.type==='token'?'{'+s.val+'}':s.val)).join('');
 function checkRule(r){
  const text=r.format.trim();
  if(!combination().some(([key])=>key===r.slot))return 'Pilih cakupan yang masih tersedia.';
  if(!text||text.length>75||!/^[A-Za-z0-9/._ -]*$/.test(text.replace(tokens,'')))return 'Periksa bagian nomor. Gunakan huruf, angka atau pemisah hingga 75 karakter.';
  if((text.match(/\{urut\}/g)||[]).length!==1)return 'Gunakan satu bagian Urutan.';
  if(r.cycle==='year'&&!text.includes('{tahun}'))return 'Tambahkan Tahun untuk deret yang dimulai ulang setiap tahun.';
  if(!['year','stay'].includes(r.cycle)||!Number.isInteger(r.first)||r.first<1||r.first>999999999||!Number.isInteger(r.digits)||r.digits<1||r.digits>9)return 'Periksa digit dan nomor awal.';
  return ''
 }
 function example(rule){
  if(checkRule(rule))return null;
  return D.allocation({scope:J.company},rule.slot==='*'?'PNW':rule.slot,{date:datestring()},{...rule,format:rule.format.trim()},true)
 }
 function segments(d){
  if(!d.parts)return banner('warn','Periksa pola lanjutan','Susunan ini berisi bagian yang belum dikenali.');
  const missing=Object.keys(names).filter(k=>!d.parts.some(v=>v.type==='token'&&v.val===k));
  return h`<div class="nr-segs" role="list" aria-label="Susunan bagian nomor">${d.parts.map((s,i)=>h`<div class="nr-seg" role="listitem" data-si="${i}">
   <select class="in nr-sep" aria-label="Pemisah sebelum bagian ${i+1}" data-sep>${opt(seps.some(([v])=>v===s.sep)?seps:[...seps,[s.sep,s.sep]],s.sep)}</select>
   <div class="nr-seg-col">${s.type==='token'?h`<span class="nr-tok">${names[s.val]}</span>`:h`<input class="in nr-lit" type="text" maxlength="75" data-lit value="${s.val}" placeholder="Teks" aria-label="Teks tetap bagian ${i+1}">`}<small class="num muted" data-hint></small></div>
   <div class="nr-seg-m">${IB('chev-left','Geser ke kiri bagian '+(i+1),'nr-seg-move',{small:true,disabled:!i,data:{by:-1}})}${IB('chev-right','Geser ke kanan bagian '+(i+1),'nr-seg-move',{small:true,disabled:i===d.parts.length-1,data:{by:1}})}${IB('x','Hapus bagian '+(i+1),'nr-seg-del',{small:true})}</div>
  </div>`)}</div>
  <div class="nr-add row-w">${[...missing,'text'].map(key=>B('+ '+(names[key]||'Teks tetap'),'nr-seg-add',null,'t',{small:true,data:{id:key}}))}</div>`
 }
 function editRule(slot){
  if(!active()||!combination().some(([k])=>k===slot))return denied();
  const scope=J.company;
  if(!draft||draft.route!==route||draft.scope!==scope){
   const rule=defaultsFor(slot);
   draft={scope,route,rule,parts:parts(rule.format),baseline:JSON.stringify(D.library().series),dirty:false}
  }
  const r=draft.rule;
  AppData.designDraft=draft;
  return page('Atur deret nomor',h`${head('Atur deret nomor',{crumb:crumb([['Register nomor','#nomor/deret'],['Atur deret nomor']]),text:J.org().name})}
   <form id="num-builder" class="stack" autocomplete="off">
    ${card('Pengaturan umum',h`<div class="fg fg-a">
      ${option('slot','Cakupan',combination(),r.slot)}${option('cycle','Mulai ulang',[['year','Setiap tahun'],['stay','Tanpa mulai ulang']],r.cycle)}
      ${numeric('digits','Digit urutan',r.digits,1,{max:9})}${numeric('first','Nomor awal',r.first,1,{max:999999999})}
    </div>`)}
    ${card('Susunan format nomor',h`<div class="stack-s"><p class="muted small">Pilih bagian dan pemisah. Gunakan panah untuk mengubah urutan.</p>
      <section class="nr-fam"><div class="nr-fam-h"><div><strong id="nr-target">${combination().find(([k])=>k===r.slot)[1]}</strong><span class="muted small">${J.org().name}</span></div>
       <span class="num small muted" role="status">Nomor contoh <b id="example-number"></b></span></div>
       <div id="nr-parts" class="stack-s">${segments(draft)}</div>
       <div id="nr-msg" class="err" role="alert" hidden></div>
       <details class="grp nr-adv"${at({open:!draft.parts})}><summary>Pola lanjutan (format teknis)</summary>
        <div class="nr-adv-b">${field('format','Pola teknis',r.format,{limit:75,full:true,note:'Penanda yang tersedia {usaha}, {jenis}, {tahun}, {bulan}, {urut}.'})}</div>
       </details>
      </section><p class="muted small">Nomor contoh mengikuti deret dan tanggal hari ini. Nomor diambil saat penerbitan. Nomor lama tetap tersimpan.</p>
     </div>`)}
    <div class="v3-actions">${B('Batal','#nomor/deret')}${B('Pulihkan','nr-reset',null,'t')}${send('Simpan deret','check')}</div>
   </form>`,'nomor')
 }
 function paint(f,structure=false){
  const d=draft,r=d.rule,sample=example(r);
  if(structure)$('#nr-parts',f).innerHTML=String(segments(d));
  const text=checkRule(r)||(sample?.conflict?'Format menghasilkan nomor yang pernah diterbitkan. Ubah format atau nomor awal.':'');
  const err=$('#nr-msg',f);err.hidden=!text;err.textContent=text;
  $('#example-number',f).textContent=sample?.number||'–';
  $('#nr-target',f).textContent=combination().find(([k])=>k===r.slot)?.[1]||'';
  const tags={usaha:J.org().code,jenis:r.slot==='*'?'PNW':r.slot,tahun:datestring().slice(0,4),bulan:datestring().slice(5,7),urut:sample?String(sample.seq).padStart(r.digits,'0'):'–'};
  $$('[data-hint]',f).forEach((n,i)=>{const s=d.parts[i];n.textContent=s.type==='token'?tags[s.val]:'Teks tetap'});
  Languages.apply($('#nr-parts',f))
 }

 function resetRule(f,slot=draft.rule.slot){
  draft.rule=defaultsFor(slot);draft.parts=parts(draft.rule.format);draft.dirty=false;
  for(const [key,v] of Object.entries(draft.rule))if(f.elements.namedItem(key))f.elements.namedItem(key).value=v;
  paint(f,true)
 }
 function edited(f,redraw=false){
  if(!draft.parts)return;
  draft.dirty=true;f.elements.format.value=draft.rule.format=encode(draft.parts);
  paint(f,redraw)
 }
 function changeParts(b,{act,id,by}){
  const f=b.closest('#num-builder'),d=draft;
  if(!f||!active()||!d?.parts||d.scope!==J.company)return;
  const a=d.parts;let i=Number(b.closest('[data-si]')?.dataset.si),target;
  if(act==='nr-seg-add'){
   if(!Object.hasOwn(names,id)&&id!=='text')return;
   a.push({type:id==='text'?'text':'token',val:id==='text'?'':id,sep:a.length?'/':''});i=a.length-1;
   target=id==='text'?'[data-lit]':'select'
  }else if(a[i]){
   if(act==='nr-seg-del'){
    const [gone]=a.splice(i,1);if(!i&&a.length)a[0].sep=gone.sep;
    i=Math.min(a.length-1,i);target='select'
   }else{
    const n=i+Number(by);if(!a[n]||Math.abs(+by)!==1)return;
    const s=a[i],other=a[n];
    a[i]={...other,sep:s.sep};a[n]={...s,sep:other.sep};i=n;
    target='[data-by="'+by+'"]:not(:disabled)'
   }
  }else return;
  edited(f,true);
  const row=$('.nr-seg[data-si="'+i+'"]',f);
  ((row&&($(target,row)||$('select',row)))||$('.nr-add button',f))?.focus()
 }
 for(const id of ['nr-seg-add','nr-seg-del','nr-seg-move'])on(id,changeParts);
 on('nr-reset',b=>{const f=b.closest('#num-builder');if(f&&active()&&draft?.scope===J.company)resetRule(f)});
 on('num-rule',(_,{id})=>{if(active())go('#nomor/atur/'+(id||'*'))});
 AppData.steps.push(()=>{
  const f=$('#num-builder');
  if(!f){draft=null;return}
  if(!draft||!active())return;
  paint(f);
  f.elements.slot.onchange=ev=>{
   const slot=ev.target.value;
   if(slot===draft.rule.slot)return;
   if(!draft.dirty)return resetRule(f,slot);
   ev.target.value=draft.rule.slot;
   confirmAction('Ganti cakupan?','Perubahan deret ini belum disimpan.','Ganti cakupan',()=>resetRule(f,slot),true,'Tetap di sini')
  };
  f.addEventListener('input',ev=>{
   const t=ev.target;
   if(t.name==='slot')return;
   const i=Number(t.closest('[data-si]')?.dataset.si);
   if(Number.isInteger(i)&&draft.parts?.[i]){
    draft.parts[i][t.hasAttribute('data-sep')?'sep':'val']=t.value;
    edited(f);return
   }
   if(!['cycle','format','digits','first'].includes(t.name))return;
   draft.rule[t.name]=['digits','first'].includes(t.name)?Number(t.value):t.value;
   if(t.name==='format')draft.parts=parts(t.value);
   draft.dirty=true;paint(f,t.name==='format')
  });
  f.onsubmit=ev=>{
   ev.preventDefault();if(!draft||!active()||draft.scope!==J.company)return;
   const r={...draft.rule,format:draft.rule.format.trim()},o=D.library(),msg=$('#nr-msg',f);
   const fail=t=>{msg.textContent=t;msg.hidden=false;msg.tabIndex=-1;msg.focus();return false};
   if(draft.baseline!==JSON.stringify(o.series))return fail('Deret telah berubah. Buka kembali pengaturan untuk melihat perubahan terakhir.');
   if(draft.parts?.some(s=>s.type==='text'&&(!s.val.trim()||!/^[-/._ A-Za-z0-9]+$/.test(s.val))))return fail('Isi teks tetap dengan huruf, angka atau pemisah, atau hapus bagian kosong.');
   if(checkRule(r))return fail(checkRule(r));
   const test=example(r);
   if(test.conflict||D.duplicate(test.number,J.company))return fail('Format menghasilkan nomor yang pernah diterbitkan. Ubah format atau nomor awal.');
   o.series[r.slot]=r;
return Bridge.profile('series',r.slot,r,'#nomor/deret')
  }
 });
})();
