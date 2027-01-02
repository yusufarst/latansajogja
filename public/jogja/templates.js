'use strict';
// Supplier templates, navigation and forms. Configuration is independent for each company.
(()=>{
 const J=AppData.project,D=Docs,{button,form,end,option,body,details,numeric}=Tools;
 const scope=()=>J.company,lib=()=>D.library(scope()),templates=()=>D.list(scope()),label=(choices,k)=>choices.find(x=>x[0]===k)?.[1]||k;
 const normal=[['daftar','Jenis dokumen'],['kategori','Kategori'],['variabel','Variabel bersama'],['kop','Kop & tanda tangan']];
 const allowed=()=>isOwner&&J.org().active!==false;
 const name='Templat dokumen',codeName=k=>D.spec(k)?.name||J.titles[k]||k;
 let term='',layout='folder';
 const shelf=(l,note,caption,noun)=>h`<ul class="fol" aria-label="${caption}">${l.map(
      (g)=>h`<li data-key="${g.key}"><a href="#templat/folder/${g.key}"><span class="fol-i">${U.icon(
            'folder')}</span><span class="grow"><b>${g.label}</b><small><span class="num">${fmt(
              g.rows.length)}</span> ${noun}${note(g)?', '+note(g):''}</small></span></a></li>`)}</ul>`;
 function renderTypes(cat){
  const records=templates().filter(t=>(!cat||t.category===cat)&&norm([t.name,t.key,lib().categories[t.category]].join(' ')).includes(norm(term)));
  if(layout==='folder'&&!cat&&!term)return shelf(Object.entries(lib().categories).map(([key,label])=>({key,label,rows:records.filter(t=>t.category===key)})),()=>'',name,'jenis dokumen');
  return tbl(records,[
   col('Jenis dokumen',x=>U.docTitle(x.name,x.key),{head:true,sub:x=>lib().categories[x.category]}),
   col('Berlaku untuk',x=>label(D.uses,x.use),{p:2}),
   col('Versi',x=>'v'+x.version,{p:2}),col('Status',x=>st(!x.active?'Nonaktif':x.optional?'Opsional':'Wajib',!x.active?'netral':x.optional?'info':'ok'),{stat:true}),
   col('',x=>h`<div class="row">${button('Ubah','tpl-edit',x.key,'edit')}${more('tpl-actions',x.key)}</div>`,{acts:true,w:'147px'})
  ],{caption:name,href:x=>'#templat/detail/'+x.key,empty:empty('Belum ada jenis dokumen','Coba kata lain atau tambahkan jenis baru.')})
 }
 function typeList(category){
  const c=lib().categories[category],table=!!c||layout==='table'||term;
  const tools=bar(h`${c?B('Semua kategori','#templat','arrow-left'):''}${find('Cari nama atau kode','tpl-search',term)}`,c?h`<b>${c}</b>`:segment([['folder','Folder','folder'],['table','Tabel','table']],layout,'tpl-layout'));
  return h`<div class="${table?'card':'fol-p'}" id="tpl-container">${tools}<div id="tpl-list">${renderTypes(category)}</div></div>`
 }
 function variant(x){
  const versions=D.archive(x.key);
  return body(card(x.name,facts([['Perusahaan',J.org().name],['Kode',x.key],['Kategori',lib().categories[x.category]],['Berlaku untuk',label(D.uses,x.use)],['Acuan',x.depends?codeName(x.depends):'Tidak ada'],['Bentuk','A4 · '+(x.orientation==='landscape'?'Lanskap':'Potret')],['Tabel',label(tables,x.table)],['Perhitungan',label(D.math,x.formula)],['Isian khusus',x.fields.map(z=>z.name+(z.required?' (wajib)':'')).join(', ')||'–']]),{acts:h`${button('Uji di proyek','tpl-use',x.key,'folder')}${more('tpl-actions',x.key)}`}),
   card('Isi templat',h`<p class="whitespace">${x.body}</p>`),
   card('Riwayat versi',tbl(versions.slice().reverse(),[col('Versi',y=>'v'+y.version,{head:true}),col('Nama',y=>y.name),col('Disimpan',y=>y.stamp),col('',y=>button('Lihat','tpl-view',x.key+'-'+y.version,'eye'),{acts:true,w:'115px'})],{caption:'Versi templat'}),{flush:true}))
 }
 function categories(){
  return bodyCard(tbl(Object.entries(lib().categories),[col('Kategori',a=>a[1],{head:true}),col('Jenis',a=>templates().filter(z=>z.category===a[0]).length,{r:true}),col('',a=>h`<div class="row">${B('Buka','#templat/folder/'+a[0],'folder','t',{small:true})}${IB('edit','Ubah kategori','tpl-category',{small:true,data:{id:a[0]}})}</div>`,{acts:true,w:'142px'})],{caption:'Kategori dokumen'}))
 }
 function variableList(){
  const vars=[...D.sources.map(([key,name])=>({key,name,source:'Data proyek'})),...lib().variables];
  return bodyCard(tbl(vars,[col('Variabel',t=>t.name,{head:true}),col('Penanda',t=>'{'+t.key+'}'),col('Sumber',t=>t.source||'Isian bersama'),col('',t=>t.source?st('Bawaan','netral'):button('Ubah','tpl-variable',t.key,'edit'),{acts:true,w:'125px'})],{caption:'Variabel bersama'}),bar(h`<span class="muted small">Isi satu kali di Data proyek. Gunakan penanda di dalam teks templat.</span>`))
 }
 AppData.register('templat',(part,key)=>{
  if(!isOwner)return denied();const current=normal.some(([v])=>v===part)?part:'daftar',cat=part==='folder'?key:'';
  if(part==='ubah'||part==='baru')return studioView(part,key);
  if(part==='detail'){
   const x=D.spec(key);if(!x)return denied();
   return page(x.name,h`${head(x.name,{crumb:crumb([[name,'#templat'],[x.name]]),acts:allowed()?B('Ubah templat','tpl-edit','edit','p',{data:{id:key}}):''})}${variant(x)}`,'templat')
  }
  const conf={daftar:['Tambah jenis','tpl-new'],kategori:['Tambah kategori','tpl-category'],variabel:['Tambah variabel','tpl-variable'],kop:['Ubah kop','tpl-letter']};
  const [caption,act]=conf[current],t=J.org();
  const head1=head(name,{tabs:tabs(normal.map(([v,n])=>[v,n,null,'#templat/'+v]),current,name),acts:allowed()?B(caption,act,current==='kop'?'edit':'plus','p',{data:{id:cat}}):''});
  const contents=current==='kategori'?categories():current==='variabel'?variableList():current==='kop'?body(card(t.name,facts([['Alamat',t.office],['Kontak',t.email||t.phone||'–'],['Baris kop',lib().letter||'Mengikuti kontak perusahaan'],['Penanda tangan',t.signer]]),{acts:B('Identitas & logo','#pengaturan/perusahaan/'+scope(),'building','t',{small:true})}),card('Nomor & pejabat',h`<div class="row-w">${B('Penanda tangan','#pengaturan/perusahaan/'+scope(),'sign')}${B('Deret nomor','#nomor/deret','hash')}</div>`)):typeList(cat);
  return page(name,h`${head1}${contents}`,'templat')
 });
 AppData.steps.push(()=>{const el=$('#tpl-search');if(!el)return;el.oninput=()=>{term=el.value;const cat=path[1]==='folder'?path[2]:'';
  $('#tpl-container').className=cat||layout==='table'||term?'card':'fol-p';$('#tpl-list').innerHTML=String(renderTypes(cat))}});
 on('tpl-layout',(_,v)=>{layout=v.id;repaint()});
 on('tpl-category',(_,v)=>{
  if(!allowed())return;const o=lib(),key=v.id||'g'+unique().slice(0,6);
  form(v.id?'Ubah kategori':'Tambah kategori',field('name','Nama kategori',o.categories[key]||'',{required:true,full:true,limit:56}),(x,d)=>{
   if(Object.entries(o.categories).some(([k,n])=>k!==key&&norm(n)===norm(x.name)))return warn('Nama sudah dipakai.',d);
   o.categories[key]=x.name.trim();if(D.store(o,'Menyimpan kategori'))end(d,'Kategori disimpan.')
  })
 });
 on('tpl-letter',()=>{
  if(!allowed())return;const o=lib();
  form('Kop '+J.org().name,field('letter','Baris di bawah alamat',o.letter,{full:true,optional:true,limit:100,note:'Kosongkan untuk mengikuti kontak perusahaan.'}),(v,d)=>{o.letter=v.letter;if(D.store(o,'Mengubah baris kop'))end(d,'Kop disimpan.')})
 });
 on('tpl-variable',(_,v)=>{
  if(!allowed())return;const o=lib(),x=o.variables.find(a=>a.key===v.id);
  form(x?'Ubah variabel':'Tambah variabel',h`${field('name','Nama isian',x?.name||'',{required:true,limit:55})}${field('key','Penanda',x?.key||'',{limit:26,ph:'misalnya lokasi',required:true,readonly:!!x,note:'Huruf kecil, angka dan garis bawah.'})}${option('type','Jenis data',D.inputs.filter(z=>z[0]!=='choice'),x?.type)}`,(a,d)=>{
   a.key=norm(a.key);if(!/^[a-z][a-z0-9_]{1,25}$/.test(a.key)||Object.hasOwn(Object.prototype,a.key)||D.sources.some(([k])=>a.key===k)||o.variables.some(t=>t!==x&&t.key===a.key))return warn('Gunakan penanda lain.',d);
   o.variables=x?o.variables.map(t=>t===x?a:t):[...o.variables,a];
   if(D.store(o,'Menyimpan variabel proyek'))end(d,'Variabel disimpan.')
  })
 });
 const tables=[['price','Barang, jumlah, dan harga jual'],['qty','Barang dan jumlah'],['none','Tanpa tabel']];
 const orientations=[['portrait','Potret'],['landscape','Lanskap']];
 function fieldRow(a={},i=0){
  return h`<section class="grp cfg-field" data-code="${a.id||'cf'+unique().slice(0,8)}"><div class="row"><b class="grow">Isian dokumen</b>${IB('trash','Hapus isian','tpl-remove',{small:true})}</div><div class="fg fg-a">
  ${field('title'+i,'Label isian',a.name||'',{required:true,limit:52})}${option('kind'+i,'Jenis isian',D.inputs,a.type)}
  ${field('initial'+i,'Nilai awal',a.initial||'',{optional:true,limit:130})}${field('answers'+i,'Daftar pilihan',(a.options||[]).join(', '),{ph:'Pisahkan dengan koma',optional:true})}${choice('must'+i,'Wajib diisi',a.required!==false)}</div></section>`
 }
 function testCycle(k,parent){
  const visited=new Set([k]);while(parent){if(visited.has(parent))return true;visited.add(parent);parent=D.spec(parent)?.depends}return false
 }

 // PALAPA's tabbed template frame. Only the company's synthetic project may supply preview content.
 const panels=[['umum','Umum'],['isian','Isian'],['kalimat','Kalimat'],['pakai','Pemakaian'],['versi','Versi']];
 const reserved=new Set(['ORDER','RCV','TAX','BAPB','DATA','ITEMS','DOCS','CONSTRUCTOR','PROTOTYPE']);
 let studio=null,scaleObserver,frameTicket,renderTicket;
 const projects=()=>J.projects().filter(p=>p.scope===scope());
 const source=s=>projects().find(p=>p.id===s.source)||J.make({scope:scope(),id:'PRATINJAU',name:'Penyediaan perlengkapan',buyer:'Klien',items:[]});
 const versionList=x=>x?h`<div class="stack">${D.archive(x.key).slice().reverse().map(y=>h`<div class="set-r"><div class="set-l"><b>Versi ${y.version}</b><small>${y.stamp||'Versi awal'}</small></div>${button('Lihat','tpl-view',x.key+'-'+y.version,'eye')}</div>`)}</div>`:empty('Belum ada versi','Simpan templat untuk membuat versi pertama.');
 function fieldEntry(a,i,open=false){
  return h`<div class="tp-field" data-link="${a.id}">
    <div class="set-r"${at({hidden:open})}><div class="set-l"><b>${a.name||'Isian baru'}</b><small>${label(D.inputs,a.type||'text')}${a.required?' · Wajib':''}</small></div>
    ${IB('edit','Ubah isian '+(a.name||''),'tpl-change-field',{small:true})}</div>
    <div class="tp-entry"${at({hidden:!open})}>${fieldRow(a,i)}<div class="row">${B('Selesai','tpl-done',null,'t',{small:true})}</div></div>
  </div>`
 }
 function studioView(part,key){
  const existing=part==='ubah',x=existing?D.spec(key):null,o=lib(),custom=!x||x.custom;
  if(!allowed()||existing&&!x||x?.key==='PO'&&!J.buy)return denied();
  if(!studio||studio.route!==route||studio.scope!==scope()){
   const preferred=projects().find(p=>!x||D.applies(p,x))||projects()[0];
   studio={route,scope:scope(),x,custom,part:'umum',half:'isi',source:preferred?.id||'',mode:'page',page:0,idx:x?.fields?.length||0,dirty:false,
    back:x?'#templat/detail/'+x.key:key&&Object.hasOwn(o.categories,key)?'#templat/folder/'+key:'#templat',
    live:x?structuredClone(x):{key:'',name:'',category:Object.hasOwn(o.categories,key)&&key!=='cost'?key:'bid',use:'all',orientation:'portrait',depends:'',letter:'',body:'',signer:'',fields:[],table:'price',formula:'none',rate:0,formulaName:'',active:true,optional:false}}
  }
  const s=studio,v=s.live;
  AppData.designDraft=s;
  const vars=[...D.sources,...o.variables.map(a=>[a.key,a.name])];
  const deps=[['','Tanpa acuan'],['ORDER','Pesanan klien'],['RCV','Konfirmasi penerimaan'],...templates().filter(t=>t.key!==x?.key&&t.key!=='PO').map(t=>[t.key,t.name])];
  const signers=[['','Sesuai pengaturan perusahaan'],...(J.org().signers||[]).filter(t=>t.active).map(t=>[t.id,t.name+' · '+t.post])];
  const section=(id,inside)=>h`<section class="stack tp-section" data-part="${id}"${at({hidden:s.part!==id})}>${inside}</section>`;
  const usage=x?D.entries().filter(row=>row.k===x.key&&!row.old&&!row.voided).length:0;
  const title=x?.name||'Tambah jenis dokumen';
  const left=h`<form id="tpl-builder" autocomplete="off" novalidate>
   ${section('umum',h`${field('name','Nama jenis dokumen',v.name,{required:true,limit:85})}
    ${option('orientation','Ukuran kertas',orientations,v.orientation)}
    ${field('key','Kode',v.key,{required:true,limit:8,readonly:existing,ph:'Misalnya KFR'})}
    ${option('category','Kategori',Object.entries(o.categories).filter(([id])=>x?.key==='PO'?id==='cost':id!=='cost'),v.category)}
    ${field('letter','Keterangan kop khusus',v.letter||'',{optional:true,limit:90,ph:'Ikuti perusahaan'})}
    ${choice('active','Aktif',v.active!==false)}`)}
   ${section('isian',h`<div class="stack-s"><h2>Isi dokumen</h2><div class="set-r"><div class="set-l"><b>Tanggal dokumen</b><small>Diisi saat membuat dokumen</small></div></div>
    <div id="tpl-fields">${v.fields.map((a,i)=>fieldEntry(a,i,s.open===a.id))}</div>
    <div>${B('Tambah isian','tpl-add-field','plus')}</div></div>
    <div class="stack-s"><h2>Penanda tangan</h2>${option('signer','Penanda tangan',signers,v.signer||'',{required:false})}</div>
    <div class="stack-s"><h2>Rincian</h2>
     ${option('table','Tabel rincian',x?.key==='PO'?[['price','Pesanan ke pemasok']]:tables,v.table||'price')}
     ${option('formula','Perhitungan',x?.key==='PO'?[D.math[0]]:D.math,v.formula||'none')}
     ${field('formulaName','Label hasil',v.formulaName||'',{limit:48,optional:true})}
     ${field('rate','Persentase (%)',v.rate||'',{min:0,max:100,type:'number',step:0.01,optional:true})}</div>`)}
   ${section('kalimat',h`${field('body','Isi templat',v.body||'',{required:true,area:true,limit:550,rows:7,ph:'Guna memenuhi permintaan {klien} untuk {proyek}…'})}
    <div class="stack-s"><label class="flab" for="insert-source">Variabel bersama</label>${pick('insert-source','Pilih variabel',vars,'proyek')}<div>${button('Sisipkan variabel','tpl-insert','','plus')}</div></div>`)}
   ${section('pakai',h`${option('use','Berlaku untuk',custom?D.uses:D.uses.filter(([k])=>k!=='manual'),v.use||'all')}
    ${option('depends','Dokumen acuan',deps,v.depends||'',{required:false})}
    ${choice('required','Wajib untuk proyek yang sesuai',!v.optional)}
    <div class="set-r"><div class="set-l"><b>${J.org().name}</b><small>${usage} dokumen terbit</small></div></div>
    ${x?h`<div>${button('Uji di proyek','tpl-use',x.key,'folder')}<p class="muted small">Uji di proyek memakai versi tersimpan.</p></div>`:''}`)}
   ${section('versi',versionList(x))}
   <div class="err" data-error hidden role="alert"></div>
  </form>`;
  const right=h`<section class="stage" aria-label="Pratinjau" id="tp-preview"><div class="stage-h">
   <span class="row pgs" data-tp-pages></span><span class="push"></span>
   ${B(source(s).name,null,null,'',{pop:'tp-source',small:true,cls:'tp-src',end:'chev-down',aria:'Data untuk pratinjau'})}
   <span class="row zm">${IB('minus','Perkecil','tp-zoom',{small:true,data:{delta:-1}})}${B('Pas',null,null,'t',{pop:'tp-size',small:true,end:'chev-down',cls:'scale-label',aria:'Ukuran tampilan'})}${IB('plus','Perbesar','tp-zoom',{small:true,data:{delta:1}})}</span>
   </div><p class="stage-k">${icon('info','i-s')}<span>Nomor contoh <b class="num" data-number></b>. Nomor resmi baru dibuat saat dokumen terbit.</span></p>
   <div class="stage-b"><div class="paper mark" tabindex="0" aria-label="Lembar templat"></div></div></section>`;
  const tlist=panels.map(([id,label])=>({v:id,label,on:s.part===id&&s.half!=='lembar'}));
  tlist.push({v:'lembar',label:'Pratinjau',cls:'only-s',on:s.half==='lembar'});
  const state=h`<span data-tp-status>${x?st('Versi '+x.version+' dipakai','ok'):st('Draf','draf')}</span><span class="svd muted small" role="status" data-tp-scope>${J.org().name}</span>`;
  const go=B(x?'Simpan versi baru':'Simpan templat',null,null,'p',{type:'submit',form:'tpl-builder',cls:'tp-commit'});
  const full=U.docFrame({side:s.half,back:[x?'detail templat':'daftar templat',s.back],name:title,state,go,tabs:[tlist,'Pengaturan templat',{act:'tp-tab'}],left,right});
  return page(title,full,'templat',{cls:'flush tp-studio'})
 }
 function focusTab(key,focus=false){
  const s=studio,doc=$('.tp-studio .doc');
  if(!s||!doc)return;
  if(key==='lembar')s.half='lembar';else{s.half='isi';s.part=key}
  doc.classList.toggle('to-sheet',key==='lembar');
  for(const t of $$('[data-act=tp-tab]',doc)){
   const chosen=t.dataset.v===key;
   t.setAttribute('aria-selected',String(chosen));t.tabIndex=chosen?0:-1;
   if(chosen){
    t.setAttribute('aria-controls',key==='lembar'?'tp-preview':'tpl-builder');
    if(focus){t.focus({preventScroll:true});t.scrollIntoView({block:'nearest',inline:'nearest'})}
   }
  }
  const left=$('.doc-l',doc);left.scrollTop=0;
  left.setAttribute('aria-label',label(panels,s.part));
  for(const el of $$('.tp-section',doc))el.hidden=el.dataset.part!==s.part;
  sizePreview()
 }
 function sizePreview(){
  const area=$('#tp-preview');if(!studio||!area)return;
  if(studio.half==='lembar'&&!$('.tp-studio [data-act=tp-tab][data-v=lembar]')?.getClientRects().length){focusTab(studio.part);return}
  const n=J.previewScale(area,studio.mode,studio.live.orientation==='landscape');
  if(n){studio.scale=n;$('.scale-label span',area).textContent=Math.round(n*100)+'%'}
 }
 function refreshPage(){
  const s=studio,area=$('#tp-preview');if(!s||!area||!s.sheets?.length)return;
  s.page=Math.max(0,Math.min(s.sheets.length-1,s.page));
  const n=s.sheets.length;
  $('[data-tp-pages]',area).innerHTML=String(n===1?h`<span data-pages class="muted small">1 halaman</span>`:h`${IB('chev-left','Halaman sebelumnya','tp-turn',{small:true,disabled:!s.page,data:{by:-1}})}<span class="num small" role="status">${s.page+1}/${n}</span>${IB('chev-right','Halaman berikutnya','tp-turn',{small:true,disabled:s.page===n-1,data:{by:1}})}`);
  $('.paper',area).innerHTML=String(h`<div class="a4"><img class="native-paper" alt="Pratinjau templat halaman ${s.page+1}" src="${'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(s.sheets[s.page])}"></div>`);
  sizePreview()
 }
 function drawSample(){
  const s=studio,area=$('#tp-preview');if(!s||!area||scope()!==s.scope)return;
  const spec=s.live,key=(/^[A-Z][0-9A-Z]{1,7}$/.test(spec.key)&&!reserved.has(spec.key)?spec.key:'DOK'),p=source(s);
  $('.tp-src span',area).textContent=p.name;$('.tp-src',area).setAttribute('title',p.name);
  $('[data-number]',area).textContent=key==='LKW'?(p.issued?.KW||'mengikuti Kuitansi induk'):D.allocation({scope:s.scope},key,{date:datestring()},D.series(key),true).number;
  try{
   const safe={...spec,name:spec.name.trim()||'Jenis dokumen',fields:spec.fields.map(f=>f.type==='date'&&!Ranges.valid(f.initial)?{...f,initial:''}:f)};
   s.sheets=J.docPages(p,key,{date:datestring()},false,safe);
   refreshPage()
  }catch(err){
   s.sheets=[];$('[data-tp-pages]',area).replaceChildren();
   $('.paper',area).innerHTML=String(empty('Pratinjau belum bisa dibentuk','Periksa perubahan terakhir pada templat ini.',B('Coba lagi','tp-retry'),'alert'))
  }
 }

 function fieldsOf(f){
  return $$('.cfg-field',f).map(row=>{
   const a=key=>$('[name^="'+key+'"]',row);
   return {id:row.dataset.code,name:a('title').value,type:a('kind').value,required:a('must').checked,initial:a('initial').value,options:a('answers').value.split(',').map(x=>x.trim()).filter(Boolean)}
  })
 }
 function syncForm(f,dirty=true){
  const s=studio;if(!s||s.scope!==scope())return;
  const v=Object.fromEntries(new FormData(f));
  s.live={...s.live,key:v.key.trim().toUpperCase(),name:v.name,category:v.category,custom:s.custom,optional:!v.required,active:!!v.active,use:v.use,depends:v.depends,orientation:v.orientation,body:v.body,header:true,letter:v.letter,signer:v.signer,fields:fieldsOf(f),table:v.table,formula:v.formula,rate:+v.rate||0,formulaName:v.formulaName};
  const vis=(el,visible)=>{el.closest('.fld').hidden=!visible};
  vis(f.elements.rate,v.formula==='percent');vis(f.elements.formulaName,v.formula!=='none');
  for(const row of $$('.cfg-field',f)){
   const pick=$('[name^=kind]',row);
   vis($('[name^=answers]',row),pick.value==='choice');
   const start=$('[name^=initial]',row);
   if(pick.value==='date'&&start.type!=='date'){
    const initial=start.value;start.type='date';start.value=Ranges.valid(initial)?initial:'';
    if(!start.closest('.v3-day'))start.parentElement.append(start)
   }else if(pick.value!=='date'&&start.type==='date'){
    const host=start.closest('.v3-day');start.type='text';
    if(host){
     const next=start.cloneNode();next.removeAttribute('aria-hidden');next.removeAttribute('tabindex');next.value=start.value;
     host.closest('.fld').querySelector('label').htmlFor=next.id;host.replaceWith(next)
    }
   }
  }
  if(dirty){s.dirty=true;$('#tpl-builder [data-error]').hidden=true}
  $('.tp-studio .doc').classList.toggle('tp-dirty',s.dirty||!s.x);
  $('[data-tp-status]').innerHTML=String(s.dirty?st('Draf versi '+((s.x?.version||0)+1),'warn'):s.x?st('Versi '+s.x.version+' dipakai','ok'):st('Draf','draf'));
  cancelAnimationFrame(renderTicket);renderTicket=requestAnimationFrame(drawSample)
 }
 function visibleField(el){
  if(!el)return;
  const section=el.closest('.tp-section');
  if(section)focusTab(section.dataset.part);
  const entry=el.closest('.tp-entry');
  if(entry){entry.hidden=false;entry.previousElementSibling.hidden=true;studio.open=entry.parentElement.dataset.link}
 }
 function issue(el,text){
  visibleField(el);return markField(el,text)
 }
 function fieldProblem(row,fields,index){
  const a=key=>$('[name^="'+key+'"]',row);
  const f=fields[index],name=f.name.trim(),initial=f.initial.trim();
  if(!name||fields.some((x,i)=>i!==index&&norm(x.name)===norm(name)))return issue(a('title'),'Gunakan label isian yang unik.');
  if(f.type==='choice'&&(!f.options.length||initial&&!f.options.includes(initial)))return issue(a('answers'),'Isi daftar pilihan dan pastikan nilai awal termasuk di dalamnya.');
  if(initial&&(f.type==='number'&&!Number.isFinite(Number(initial))||f.type==='date'&&!Ranges.valid(initial)))return issue(a('initial'),'Periksa nilai awal dan jenis isian.');
  return true
 }
 function finishTemplate(f){
  const s=studio;
  if(!s||!allowed()||scope()!==s.scope)return;
  syncForm(f,false);
  const v=s.live,key=v.key,x=s.x,o=lib(),control=k=>f.elements.namedItem(k);
  if(!v.name.trim())return issue(control('name'),'Tulis nama jenis dokumen.');
  if(!/^[A-Z][A-Z0-9]{1,7}$/.test(key)||reserved.has(key)||(!x&&D.spec(key))||x&&x.key!==key)return issue(control('key'),'Gunakan kode unik 2–8 huruf atau angka, diawali huruf.');
  if(x&&D.spec(key)?.version!==x.version)return warn('Templat sudah diubah. Buka ulang untuk meninjau versi baru.',f);
  if(testCycle(key,v.depends))return issue(control('depends'),'Pilih acuan lain agar urutan dokumen tidak melingkar.');
  if(v.formula==='percent'&&!(v.rate>0&&v.rate<=100&&control('rate').validity.valid))return issue(control('rate'),'Masukkan persentase di atas nol sampai 100.');
  if(!v.body.trim())return issue(control('body'),'Lengkapi isi templat.');
  const vars=new Set([...D.sources.map(([k])=>k),...o.variables.map(a=>a.key)]);
  if(D.tokens(v).some(t=>!vars.has(t))||/[{}]/.test(v.body.replace(/\{[a-zA-Z0-9_-]+\}/g,'')))return issue(control('body'),'Pilih variabel yang terdaftar dari daftar sisipkan.');
  if(v.signer&&!J.org().signers?.some(x=>x.id===v.signer&&x.active))return issue(control('signer'),'Pilih penanda tangan yang masih aktif.');
  for(const [i,row] of $$('.cfg-field',f).entries())if(!fieldProblem(row,v.fields,i))return;
  const next={...v,name:v.name.trim(),fields:v.fields.map(a=>({...a,name:a.name.trim(),initial:a.initial.trim()})),version:(x?.version||0)+1,stamp:dateID(datestring())+' · '+timeID()+' · '+user.name};
  (o.versions[key]??=[]).push(next);
return Bridge.profile('template',key,next,'#templat/detail/'+key)
 }
 AppData.steps.push(()=>{
  const f=$('#tpl-builder');scaleObserver?.disconnect();cancelAnimationFrame(renderTicket);cancelAnimationFrame(frameTicket);
  if(!f){studio=null;return}
  if(!studio)return;
  f.onsubmit=ev=>{ev.preventDefault();finishTemplate(f)};
  f.oninput=ev=>{if(ev.target.id!=='insert-source')syncForm(f)};
  f.onchange=ev=>{if(ev.target.id!=='insert-source')syncForm(f)};
  scaleObserver=new ResizeObserver(()=>{cancelAnimationFrame(frameTicket);frameTicket=requestAnimationFrame(sizePreview)});
  scaleObserver.observe($('#tp-preview .stage-b'));
  focusTab(studio.half==='lembar'&&mobile()?'lembar':studio.part);
  syncForm(f,false)
 });
 on('tp-tab',(b,d)=>focusTab(d.v,true));
 on('tp-turn',(b,d)=>{if(studio){studio.page+=Number(d.by);refreshPage();$('#tp-preview .stage-b').scrollTop=0}});
 on('tp-retry',drawSample);
 const scaleList=[.25,.5,.75,1,1.25,1.5,2];
 openWith('tp-size',b=>pop(b,menu([['tp-mode','Pas halaman',studio.mode==='page'?'check':'','page'],['tp-mode','Pas lebar',studio.mode==='width'?'check':'','width'],'-',...scaleList.map(z=>['tp-mode',Math.round(z*100)+'%',studio.mode===z?'check':'',z])]),{align:'end',width:174}));
 on('tp-mode',(b,d)=>{studio.mode=Number(d.id)||d.id;sizePreview();$('.tp-studio .scale-label')?.focus({preventScroll:true})});
 on('tp-zoom',(b,d)=>{
  const old=studio.scale||1;
  studio.mode=Number(d.delta)<0?[...scaleList].reverse().find(v=>v<old-.001)||.25:scaleList.find(v=>v>old+.001)||2;
  sizePreview()
 });
 openWith('tp-source',b=>pop(b,h`<div class="pop-h"><h2>Data untuk pratinjau</h2></div><div class="pop-b">${menu([...projects().map(p=>['tp-use-source',p.name,studio.source===p.id?'check':'folder',p.id,p.id+' · '+p.buyer]),['tp-use-source','Tanpa data proyek',!studio.source?'check':'file','']])}</div>`,{align:'end',width:316}));
 on('tp-use-source',(b,d)=>{if(studio&&(!d.id||projects().some(p=>p.id===d.id))){studio.source=d.id;studio.page=0;drawSample();$('.tp-src')?.focus({preventScroll:true})}});
 on('tpl-insert',()=>{
  const t=$('#tpl-builder [name=body]'),k=$('#insert-source').value;
  if(t.value.length-t.selectionEnd+t.selectionStart+k.length+2>t.maxLength)return issue(t,'Isi templat maksimal 550 karakter.');
  t.setRangeText('{'+k+'}',t.selectionStart,t.selectionEnd,'end');t.focus();syncForm(t.form)
 });
 on('tpl-add-field',()=>{
  const box=$('#tpl-fields'),id='cf'+unique().slice(0,8);
  box.insertAdjacentHTML('beforeend',String(fieldEntry({id,type:'text',required:true},studio.idx++,true)));
  studio.open=id;syncForm(box.closest('form'));
  $('input',box.lastElementChild)?.focus()
 });
 on('tpl-remove',b=>{
  const row=b.closest('.tp-field'),f=row.closest('form');
  row.remove();syncForm(f);$('[data-act=tpl-add-field]',f)?.focus({preventScroll:true})
 });
 on('tpl-change-field',b=>{const row=b.closest('.tp-field');visibleField($('input',row));$('input',row).focus()});
 on('tpl-done',b=>{
  const row=b.closest('.tp-field'),f=row.closest('form'),i=$$('.tp-field',f).indexOf(row),fields=fieldsOf(f);
  if(!fieldProblem(row,fields,i))return;
  studio.open='';row.querySelector('.tp-entry').hidden=true;
  const summary=row.querySelector('.set-r'),item=fields[i];
  summary.hidden=false;$('b',summary).textContent=item.name;$('small',summary).textContent=label(D.inputs,item.type)+(item.required?' · Wajib':'');
  $('button',summary).setAttribute('aria-label','Ubah isian '+item.name);$('button',summary).focus();syncForm(f)
 });
 on('tpl-new',(_,v)=>{if(allowed())go('#templat/baru'+(v.id?'/'+v.id:''))});
 on('tpl-edit',(_,v)=>{if(allowed()&&D.spec(v.id))go('#templat/ubah/'+v.id)});
 openWith('tpl-actions',(b,{id})=>pop(b,menu([['#templat/detail/'+id,'Detail & versi','history'],['tpl-use','Uji di proyek','folder',id],['tpl-variant','Salin ke perusahaan','copy',id],['#nomor/deret','Deret nomor','hash']]),{align:'end'}));
 on('tpl-view',(_,{id})=>{
  if(!isOwner)return;const [key,n]=id.split('-'),y=D.spec(key,scope(),+n);if(!y)return;
  modal(y.name+' · v'+y.version,body(facts([['Bentuk',label(orientations,y.orientation)],['Status',y.active?'Aktif':'Nonaktif'],['Isian',y.fields.map(z=>z.name).join(', ')||'–'],['Tabel',label(tables,y.table)],['Formula',label(D.math,y.formula)]]),h`<p>${y.body}</p>`),closeBtn('Tutup'))
 });
 on('tpl-use',(_,{id})=>{
  if(!allowed())return;const t=D.spec(id);if(!t?.active)return tell('Aktifkan jenis ini dahulu.','warn');
  const choices=J.projects().filter(p=>!LJ.ro(p)&&(t.use==='manual'||D.applies(p,t))&&(t.custom||J.plan(p).items.some(x=>x.key===id)));
  if(!choices.length)return modal('Belum ada proyek yang sesuai','Pilih proyek yang memenuhi syarat templat.',h`${closeBtn()}${B('Buat proyek','#baru','plus','p')}`);
  form('Buka templat di proyek',option('project','Proyek',choices.map(p=>[p.id,p.name]),choices[0].id,{full:true}),(v,d)=>{
   const p=J.findProject(v.project);if(!p)return;
   if(t.custom&&(!D.applies(p,t)||t.use==='manual')){
    p.enabledDocs=[...new Set([...p.enabledDocs||[],id])];p.disabledDocs=p.disabledDocs?.filter(k=>k!==id)||[];
    if(!J.record(p,'menambahkan jenis dokumen '+t.name))return
   }
   end(d,'',J.url(p,'dok/'+id))
  },{label:'Buka dokumen'})
 });
 on('tpl-variant',(_,{id})=>{
  if(!allowed())return;const t=D.spec(id),companies=J.scopeList().filter(([k])=>k!==scope()&&J.companies[k].active!==false);
  if(!companies.length)return tell('Tambahkan perusahaan aktif terlebih dahulu.','warn');
  form('Salin varian templat',option('scope','Perusahaan tujuan',companies,companies[0][0],{full:true}),(v,d)=>{
   const target=v.scope,o=D.library(target),prior=D.spec(id,target),next=structuredClone(t);
   if(!companies.some(([k])=>k===target))return;
   if(t.depends&&!D.spec(t.depends,target)&&!['RCV','ORDER'].includes(t.depends))return warn('Salin templat acuan lebih dahulu.',d);
   if(t.depends){const deps=new Set([id]);let n=t.depends;while(n){if(deps.has(n))return warn('Acuan membentuk lingkaran di perusahaan tujuan.',d);deps.add(n);n=D.spec(n,target)?.depends}}
   next.signer='';next.letter='';next.version=(prior?.version||0)+1;next.stamp=dateID(datestring())+' · '+user.name;
   for(const x of lib().variables.filter(z=>D.tokens(t).includes(z.key)))if(!o.variables.some(q=>q.key===x.key))o.variables.push({...x});
   o.categories[t.category]??=lib().categories[t.category];(o.versions[id]??=[]).push(next);
return Bridge.copyProfile(id,target)
  },{label:'Simpan varian',note:'Data proyek, kop dan penanda tangan mengikuti perusahaan tujuan.'})
 });
})();
