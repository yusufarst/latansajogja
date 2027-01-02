'use strict';
// Original navigation, account and dialog adapters. Identity and permission data are supplied by Laravel.
const AppData=(()=>{
 const pages=new Map(),steps=[],lookups=[],installers=[],tracked=[];
 const register=(keys,fn)=>keys.split(' ').forEach(k=>pages.set(k,fn));
const people=[['owner','Owner'],['admin','Admin Operasional']];
 const profile=()=>user,roles=()=>boot.state.staff?.length?boot.state.staff:[user],thisRole=()=>user;
 const settings=()=>({}),company=()=>brand,shop=()=>({name:brand});
 const limited=()=>Object.keys(registry.store['org:companies']).length?null:(isOwner?'first-company':'site');
 const limitView=limit=>path[0]==='akun'?account():limit==='first-company'&&isOwner?
  page('Perusahaan',h`${head('Perusahaan')}${bodyCard(empty('Belum ada perusahaan','Tambahkan perusahaan pertama untuk mulai membuat proyek dan dokumen.',B('Tambah perusahaan','company-new','plus','p', {data:{action:'A-CO-01'}}),'building'))}`,'pengaturan'):
  page('Akses terbatas',bodyCard(empty('Tidak ada perusahaan yang dapat diakses','Hubungi Owner untuk mengubah cakupan akses.',B('Profil dan keamanan','#akun','user'),'lock')),'');
 const authorized=right=>Boolean(user[right]);
 const store=(key,data,message,area)=>Bridge.store(key,data,message,area);
 const log=()=>{};
 const finish=(d,msg,to)=>{if(d?.isConnected)closeDialog(d,true);if(to)go(to);else repaint();if(msg)tell(msg)};
 function account(){
  const a=profile(),part=path[1]||(innerWidth>900?'profil':'');
  const links=[
  ['profil','Profil','user','Akun','Nama Email Telepon'],
  ['sandi','Kata sandi','lock','Akun','Ubah sandi'],
  ...!isCashier?[['aman','Keamanan','shield','Akun','Verifikasi dua langkah pemulihan 2FA']]:[],
  ...isK&&!isCashier?[['pin','PIN persetujuan','lock','Akun','Ubah PIN']]:[],
  ['bahasa','Bahasa','globe','Preferensi','Indonesia English'],
  ['pemberitahuan','Pemberitahuan','bell','Preferensi','Belum dibaca'],
  ['pintasan','Pintasan papan tombol','keyboard','Preferensi','Keyboard Ctrl'],
  ['tentang','Tentang aplikasi','info','Preferensi','Akses peran']
 ];
 const back=accountReturn||'#'+controller.home;
 const seek=()=>h`<div class="find">${icon('search')}<input class="in" type="search" data-atur placeholder="Cari pengaturan" aria-label="Cari pengaturan" autocomplete="off" spellcheck="false"></div>`;
 const list=(phone,rail=false)=>h`<nav class="${phone?'set-m':''}" aria-label="Bagian pengaturan" data-v3-index>${[...new Set(links.map(x=>x[3]))].map(g=>h`<div class="set-g">${rail?'':h`<h2>${g}</h2>`}${links.filter(x=>x[3]===g).map(([key,title,ic,group,terms])=>h`<a href="#akun/${key}" data-terms="${title+' '+group+' '+terms}"${at({'aria-current':part===key?'page':null,'data-tip':rail?title:null,'data-tip-side':rail?'right':null})}>${icon(ic)}<span class="grow">${title}</span>${phone?icon('chev-right'):''}</a>`)}</div>`)}<p class="set-no" role="status" hidden>Tidak ada pengaturan yang cocok.</p></nav>`;
 const accountNav=rail=>h`<div class="nav set-n"><a class="set-back" href="${back}"${at({'data-tip':rail?'Kembali ke aplikasi':null,'data-tip-side':rail?'right':null})}>${icon('arrow-left')}<span>Kembali ke aplikasi</span></a>${rail?'':seek()}${list(false,rail)}</div>`;
 if(!part)return page('Pengaturan',h`<div class="set-p"><header class="set-h">${IB('arrow-left','Kembali ke aplikasi',back)}<h1>Pengaturan</h1></header>${seek()}${list(true)}</div>`,'akun',{cls:'set'});
 let detail='';
  if(part==='profil')detail=card('Profil',h`<form id="acc" class="stack">${field('name','Nama',a.name,{required:true,limit:80})}${field('email','Email',a.email,{type:'email',required:true})}<div>${send('Simpan perubahan','check','p',isK?'ACC-PROFILE':'A-AUTH-08')}</div></form>`);
else if(part==='sandi')detail=card('Ubah kata sandi',h`<form id="acc-secret" class="stack">${field('before','Kata sandi saat ini','',{type:'password',required:true})}${field('next','Kata sandi baru','',{type:'password',required:true})}${field('repeat','Ulangi kata sandi','',{type:'password',required:true})}<div>${send('Simpan')}</div></form>`);
 else if(part==='aman')detail=card('Verifikasi dua langkah',h`<div class="stack">${facts([['Status',st(user.two?'Aktif':'Belum aktif',user.two?'ok':'netral')],['Kebijakan',isOwner?'Wajib untuk Owner':'Pilihan akun']])}<div><a href="/settings/two-factor" class="btn">Kelola verifikasi dua langkah</a></div></div>`);
  else if(part==='bahasa')detail=card('Bahasa aplikasi',h`<div class="set-c"><div class="set-r"><div class="set-l"><b id="set-bahasa">Bahasa</b><small>Struk dan dokumen tetap dalam bahasa Indonesia.</small></div>${Languages.options('set-bahasa')}</div></div>`);
 else if(part==='pemberitahuan')detail=card('Saat membuka lonceng',h`<div class="set-c"><div class="set-r"><div class="set-l"><b>Pilihan awal</b><small>Semua pemberitahuan tetap dapat dibuka.</small></div>${choice('only-new','Tampilkan yang belum dibaca',load('personal:unread',false))}</div></div>`);
 else if(part==='pintasan')detail=card('Pintasan papan tombol',keyFacts());
else if(part==='tentang')detail=card('Akun',h`<div class="stack">${facts([['Peran',user.job],['Aplikasi',brand]])}${B('Keluar','leave','logout')}</div>`);
 else return denied();
 const title=links.find(x=>x[0]===part)[1];
 return page(title,h`<div class="set-p"><header class="set-h">${IB('arrow-left','Kembali ke daftar pengaturan','#akun',{cls:'set-up'})}<h1>${title}</h1></header>${detail}</div>`,'akun',{accountNav,cls:'set',section:'Pengaturan'})
}
register('akun',account);
steps.push(()=>{
 if(path[0]!=='akun')return;
 for(const box of $$('[data-atur]'))box.oninput=()=>{
  const index=$('[data-v3-index]',box.parentElement.parentElement),q=norm(box.value);let matches=0;
  for(const group of $$('.set-g',index)){
   for(const a of $$('a',group)){
    a.hidden=!norm(a.textContent+' '+a.dataset.terms).includes(q);if(!a.hidden)matches++
   }
   group.hidden=!$('a:not([hidden])',group)
  }
  $('.set-no',index).hidden=matches!==0
 };
 const pref=$('[name=only-new]');if(pref)pref.onchange=()=>{if(!save('personal:unread',pref.checked)){pref.checked=!pref.checked;tell('Pilihan belum disimpan. Coba lagi.','bad')}else tell('Pengaturan disimpan.')};
});
 function bind(){
 const a=$('#acc'),sec=$('#acc-secret');
 if(a)a.onsubmit=e=>{e.preventDefault();Bridge.submit('PATCH','/settings/profile',Object.fromEntries(new FormData(a)))};
 if(sec)sec.onsubmit=e=>{e.preventDefault();const v=Object.fromEntries(new FormData(sec));Bridge.submit('PUT','/settings/password',{current_password:v.before,password:v.next,password_confirmation:v.repeat})};
  for(const f of steps)f();
 }
 function install(){user.name=profile().name;for(const f of installers)f()}
 const pageHook=()=>pages.get(path[0])?.(path[1]||'',path[2]||'');
 const results=mode=>{
  if(mode!=='all')return [];
  const master=controller.navigation().some(page=>page.href==='#klien');
  const links=master?[
   {label:'Klien',group:'Halaman',href:'#klien',icon:'users',only:true},
   {label:'Supplier',group:'Halaman',href:'#pemasok',icon:'users',only:true},
   {label:'Barang & jasa',group:'Halaman',href:'#barang',icon:'package',only:true}
  ]:[];
  const rows=lookups.flatMap(f=>f()),isProduct=x=>x.href?.startsWith('#barang/');
  // The catalog record opens before a stock shortcut for the same barcode.
  return [...links,{label:'Profil dan keamanan',group:'Akun',icon:'users',href:'#akun'},
   ...rows.filter(isProduct),...rows.filter(x=>!isProduct(x))]
 };
 const focusFail=(where,msg)=>{where?.focus();return tell(msg,'warn')};
 const audit=()=>load('org:history',[]).filter(v=>isOwner||v.by===user.name);
 return {install,register,people,limited,limitView,settings,profile,roles,authorized,thisRole,company,shop,log,audit,store,finish,focusFail,bind,page:pageHook,results,steps,installers,lookups};
})();


// Reusable dialog, attachment, export and local printing adapters.
const Tools=(()=>{
 const button=(label,act,id,ic=null,kind='t',extra={})=>B(label,act,ic,kind,{small:true,data:{id},...extra});
 const details=(label,inside,open=false)=>h`<details class="grp"${at({open})}><summary><b>${label}</b></summary><div class="stack">${inside}</div></details>`;
 const numeric=(id,title,v=0,minimum=0,other={})=>field(id,title,v,{mode:'numeric',type:'number',min:minimum,step:1,max:999999999999,required:true,...other});
 const option=(id,title,values,now,other={})=>field(id,title,now??values[0]?.[0],{options:values,required:true,...other});
 const today=(id='date',title='Tanggal',v=datestring())=>field(id,title,v,{type:'date',required:true,max:datestring()});
 const attachment=(name='file',label='Lampiran',accept='.pdf,image/jpeg,image/png,image/webp',required=false,capture=false)=>h`<div class="fld full"><label class="flab" for="upl-${name}">${label}</label><input class="in" type="file"${at({id:'upl-'+name,name,accept,required,capture:capture?'environment':null})}></div>`;
 const dateOk=s=>Boolean(s&&/^\d{4}-\d\d-\d\d$/.test(s)&&s<=datestring());
 const code=(aa='D')=>aa+'-'+datestring().slice(2).replaceAll('-','')+'-'+unique().slice(0,5).toUpperCase();
 const amountOK=(s,min=1)=>/^\d{1,13}$/.test(String(s))&&Number.isSafeInteger(+s)&&+s>=min;
 const minor=s=>{const m=String(s).trim().replace(',','.').match(/^(\d{1,8})(?:\.(\d{1,3}))?$/);return m?Number(m[1])*1000+Number((m[2]||'').padEnd(3,'0')):null};
 const round=(n,m)=>Number((BigInt(n)*BigInt(m)+500n)/1000n);
 const body=(...xs)=>h`<div class="stack">${xs}</div>`;
 const form=(title,html,submit,opt={})=>{
  const d=modal(title,h`<div class="fg fg-a">${html}</div>`,h`${opt.extra||''}${closeBtn(opt.back||'Batal')}${send(opt.label||'Simpan',opt.icon||'check',opt.danger?'dp':'p',opt.action||'')}`,async(v,d,e)=>{
   if(d.dataset.busy)return;
   const f=e.target;
   if(f.querySelector('input[type=date]')&&[...f.querySelectorAll('input[type=date][max]')].some(z=>z.value&&z.value>z.max))return warn('Tanggal melebihi batas.',d);
   for(const el of f.querySelectorAll('input[required],textarea[required]'))if(!el.disabled&&el.type!=='file'&&!el.value.trim()){return markField(el,'Lengkapi isian wajib.')}
   d.dataset.busy='yes';
   try{await submit(v,d,f,e.submitter)}catch(err){warn(err.userMessage||'Periksa isian dan berkas, lalu coba lagi.',d);console.error(err.name,err.message)}finally{delete d.dataset.busy}
  },{guard:true,width:opt.width||566,text:opt.note||'',after:opt.after,cls:opt.cls||''});
  return d
 };
 const end=(d,m,to)=>AppData.finish(d,m,to);
 async function prepareUpload(f,photo=false){
  if(!f?.size)return null;
  if(!['application/pdf','image/jpeg','image/png','image/webp'].includes(f.type))throw {userMessage:'Pilih PDF, JPEG, PNG, atau WebP.'};
  if(f.size<=10485760&&(!photo||f.type==='application/pdf'))return f;
  if(f.type==='application/pdf'||f.size>52428800)throw {userMessage:'Pilih berkas hingga 10 MB.'};
  const image=await createImageBitmap(f);
  try{
   const scale=Math.min(1,2560/Math.max(image.width,image.height));if(scale===1&&f.size<=10485760)return f;
   const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(image.width*scale));canvas.height=Math.max(1,Math.round(image.height*scale));
   const ctx=canvas.getContext('2d');ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(image,0,0,canvas.width,canvas.height);
   const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.88));
   if(!blob||blob.size>10485760)throw {userMessage:'Pilih foto hingga 10 MB.'};
   return new File([blob],/\.jpe?g$/i.test(f.name)?f.name:f.name.replace(/\.[^.]*$/,'')+'.jpg',{type:'image/jpeg',lastModified:f.lastModified})
  }finally{image.close()}
 }
 async function file(f,required=false,photo=false){
 if(!f?.size){if(required)throw {userMessage:'Pilih berkas terlebih dahulu.'};return null}
 f=await prepareUpload(f,photo);
 return {name:f.name,data:URL.createObjectURL(f),file:f,date:datestring(),owner:user.name}
}
 function download(blob,name){
  const a=document.createElement('a');a.download=name.replace(/[\\/:*?"<>|]/g,'-');a.href=URL.createObjectURL(blob);document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(a.href),45000)
 }
function asBlob(x){return x?.file}
 function showFile(z){if(!z)return tell('Berkas tidak ditemukan.','warn');const url=z.url||z.data;if(!/^\/(?:documents|attachments|products)\//.test(url)&&!strBlob(url))return tell('Berkas tidak tersedia.','warn');window.open(url,'_blank','noopener,noreferrer')}
 const strBlob=url=>String(url).startsWith('blob:'+location.origin+'/');
 function printView(title,html,cls=''){
  modal(title,h`<div id="slip" class="print-demo ${cls}">${html}</div>`,h`${closeBtn('Tutup')}${B('Cetak','browser-print','print','p')}`,null,{cls:'receipt-d',width:840})
 }
 on('browser-print',()=>window.print());
 const xml=s=>String(s??'').replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g,'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
 const bytes=x=>typeof x==='string'?new TextEncoder().encode(x):x;
 const le=(x,n)=>Array.from({length:n},(_,i)=>(x>>>(8*i))&255);
 const word=x=>le(x,2),long=x=>le(x,4);
 function zip(files,type='application/zip'){
  const list=[],dir=[];let pos=0,len=0;
  for(const [path,value] of files){
   const n=bytes(path.replace(/(\.\.)|[\\]/g,'_')),v=bytes(value);let z=-1;
   for(const byte of v){z^=byte;for(let k=0;k<8;k++)z=(z>>>1)^((z&1)?0xedb88320:0)}
   const common=[...word(20),...word(2048),0,0,0,0,...word(33),...long(~z),...long(v.length),...long(v.length),...word(n.length),0,0];
   const header=Uint8Array.from([80,75,3,4,...common,...n]);
   const center=Uint8Array.from([80,75,1,2,...word(20),...common,0,0,0,0,0,0,0,0,0,0,...long(pos),...n]);
   list.push(header,v);dir.push(center);pos+=header.length+v.length;len+=center.length
  }
  return new Blob([...list,...dir,Uint8Array.from([80,75,5,6,0,0,0,0,...word(dir.length),...word(dir.length),...long(len),...long(pos),0,0])],{type});
 }
 function excel(title,headers,rows){
  const ss='http://schemas.openxmlformats.org/spreadsheetml/2006/main',rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships',pkg='http://schemas.openxmlformats.org/package/2006/relationships';
  const sheet='<worksheet xmlns="'+ss+'"><cols>'+headers.map((c,i)=>'<col min="'+(i+1)+'" max="'+(i+1)+'" width="24" customWidth="1"/>').join('')+'</cols><sheetData>'+[headers,...rows].map((row,i)=>'<row r="'+(i+1)+'">'+row.map((v,j)=>'<c r="'+String.fromCharCode(65+j)+(i+1)+'" '+(typeof v==='number'&&Number.isFinite(v)?'t="n"><v>'+v+'</v>':'t="inlineStr"><is><t xml:space="preserve">'+xml(v)+'</t></is>')+'</c>').join('')+'</row>').join('')+'</sheetData></worksheet>';
  const files=[['[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>'],['_rels/.rels','<Relationships xmlns="'+pkg+'"><Relationship Id="rId1" Type="'+rel+'/officeDocument" Target="xl/workbook.xml"/></Relationships>'],['xl/workbook.xml','<workbook xmlns="'+ss+'" xmlns:r="'+rel+'"><sheets><sheet name="Data laporan" sheetId="1" r:id="rId1"/></sheets></workbook>'],['xl/_rels/workbook.xml.rels','<Relationships xmlns="'+pkg+'"><Relationship Id="rId1" Type="'+rel+'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>'],['xl/worksheets/sheet1.xml',sheet]];
  download(zip(files,'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),title+'.xlsx')
 }
 async function parseFile(f){
  const bad={userMessage:'Periksa format berkas dan judul kolom. Gunakan template, CSV, atau TSV hingga 2 MB.'};
  if(!f?.size||f.size>2000000)throw bad;
  if(!/\.xlsx$/i.test(f.name))return (await f.text()).replace(/^\uFEFF/,'').trim().split(/\r?\n/).map(l=>l.split(l.includes('\t')?'\t':l.includes(';')?';':',').map(v=>v.trim().replace(/^"|"$/g,'')));
  const a=new Uint8Array(await f.arrayBuffer()),v=new DataView(a.buffer),u=(i,n=4)=>n===2?v.getUint16(i,true):v.getUint32(i,true);
  let end=a.length-22;while(end>=0&&u(end)!==0x06054b50)end--;if(end<0)throw bad;
  let c=u(end+16),result={},count=u(end+10,2);if(count>250)throw bad;
  for(let i=0;i<count;i++){
   if(u(c)!==0x02014b50)throw bad;
   const n=u(c+28,2),off=u(c+42),key=new TextDecoder().decode(a.slice(c+46,c+46+n)),len=u(c+20),start=off+30+u(off+26,2)+u(off+28,2);
   if(['xl/sharedStrings.xml','xl/worksheets/sheet1.xml'].includes(key)){
    if(u(c+24)>6000000||start+len>a.length)throw bad;
    let data=a.slice(start,start+len);if(u(c+10,2)===8){
     const stream=new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
     let total=0,chunks=[];for(;;){const {done,value}=await stream.read();if(done)break;total+=value.length;if(total>6000000){stream.cancel();throw bad}chunks.push(value)}
     data=new Uint8Array(await new Blob(chunks).arrayBuffer())
    }else if(u(c+10,2)!==0)throw bad;
    const src=new TextDecoder().decode(data);if(src.includes('<!DOCTYPE')||src.includes('<!ENTITY'))throw bad;
    result[key]=new DOMParser().parseFromString(src,'application/xml')
   }
   c+=46+n+u(c+30,2)+u(c+32,2)
  }
  const str=Array.from(result['xl/sharedStrings.xml']?.getElementsByTagName('si')||[],x=>x.textContent);
  const rows=result['xl/worksheets/sheet1.xml']?.getElementsByTagName('row');if(!rows||!rows.length||rows.length>1001)throw bad;
  return Array.from(rows,r=>{const row=[];for(const cell of r.getElementsByTagName('c')){
   const i=(cell.getAttribute('r')||'A').charCodeAt(0)-65;if(i<0||i>25||cell.querySelector('f'))throw bad;
   const val=cell.textContent.trim();row[i]=cell.getAttribute('t')==='s'?str[+val]:val
  }return row})
 }
 function importRows(title,headers,sample,validate,apply){
  const d=form(title,h`<div class="full">${B('Unduh template','template-local','download')}</div>${attachment('sheet','Berkas data','.xlsx,.tsv,.csv',true)}<div class="fld full"><label class="flab" for="pasted">Atau tempel dari Excel</label><textarea class="in" id="pasted" name="pasted" rows="4" placeholder="${headers.join(' · ')}"></textarea></div>`,async(v,dlg,f)=>{
   const list=v.pasted.trim()?v.pasted.trim().split(/\r?\n/).map(r=>r.split('\t')):await parseFile(f.elements.sheet.files[0]);
   if(norm(list[0]?.[0])===norm(headers[0]))list.shift();
   if(!list.length||list.length>1000)return warn('Masukkan antara 1 dan 1.000 baris.',dlg);
   const all=list.map((r,i)=>({r,err:validate(r,list,i)||''})),bad=all.filter(x=>x.err);
   const preview=tbl(all,[col(headers[0],x=>x.r[0],{head:true}),col(headers[1],x=>x.r[1]),col('Pemeriksaan',x=>x.err||st('Siap','ok'))],{caption:title});
   modal('Periksa impor',h`${bad.length?banner('warn',bad.length+' baris perlu diperbaiki','Tidak ada perubahan sampai semua baris valid.'):''}${preview}`,h`${closeBtn('Kembali')}${bad.length?'':send('Terapkan '+list.length+' baris')}`,(_,ok)=>{if(bad.length||!apply(list))return;closeDialog(ok,true);end(dlg,'Data diimpor.')},{width:720});
  },{label:'Periksa data'});
  d.querySelector('[name=sheet]').required=false;
  d.querySelector('[data-act=template-local]').onclick=()=>excel('Template '+title,headers,[sample]);return d
 }
 function label(x,codes=[x.sku,x.bc].filter(Boolean)){
  return window.JogjaLabels.open(x,codes)
 }
 // Code 128 B, printable ASCII only.
 function barcode(str){
 const alphabet='212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'.split(' ');
 if(!/^[ -~]{1,64}$/.test(str))return '';
 const codes=[104,...Array.from(str,c=>c.charCodeAt(0)-32)];codes.push((104+codes.slice(1).reduce((a,c,i)=>a+c*(i+1),0))%103,106);
 let x=10,bars=[];for(const k of codes){[...alphabet[k]].forEach((w,i)=>{if(i%2===0)bars.push(h`<rect x="${x}" y="0" width="${w}" height="36"/>`);x+=+w})}
 return h`<svg width="100%" height="42" viewBox="0 0 ${x+10} 36" preserveAspectRatio="none" aria-hidden="true">${bars}</svg>`
 }
 return {button,details,numeric,option,today,attachment,dateOk,code,amountOK,minor,round,body,form,end,file,prepareUpload,download,asBlob,showFile,printView,excel,zip,parseFile,importRows,label,barcode}
})();
