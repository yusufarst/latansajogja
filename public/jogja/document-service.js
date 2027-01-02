'use strict';
// Supplier-only document specifications. No dynamic code evaluation or access to purchase fields through customer formulas.
const Docs=(()=>{
 const project=()=>AppData.project;
 const preset={
  PNW:['Surat Penawaran Harga','bid','Bersama surat ini kami mengajukan penawaran harga atas barang dan jasa berikut.'],
  SJ:['Surat Jalan','send','Mohon diterima barang berikut dalam keadaan baik.'],
  BAPB:['Berita Acara Pemeriksaan Barang','send','Pemeriksaan dilakukan atas barang yang telah diterima.'],
  BAST:['Berita Acara Serah Terima','send','Pihak pertama menyerahkan dan pihak kedua menerima barang sebagaimana rincian di bawah ini.'],
  INV:['Invoice','bill','Rincian penagihan atas barang yang diserahkan.'],
  NOTA:['Nota','bill','Rincian pembelian.'],
  KW:['Kuitansi','bill','Telah diterima dari pihak yang disebutkan di bawah ini.'],
  KWP:['Kuitansi Pembayaran','bill','Telah diterima pembayaran atas tagihan yang tercantum di bawah ini.'],
  SPP:['Surat Permintaan Pembayaran','bill','Kami mengajukan permintaan pembayaran atas tagihan terlampir.'],
  LKW:['Lampiran Kuitansi','bill','Rincian kuitansi terlampir.'],
  PO:['Surat Pesanan ke pemasok','cost','Pesanan berikut disampaikan kepada pemasok.']
 };
 const baseCats={bid:'Penawaran & pesanan',send:'Pengiriman & serah terima',bill:'Tagihan & pembayaran',cost:'Pembelian'};
 const inputs=[['text','Teks pendek'],['long','Paragraf'],['number','Angka'],['date','Tanggal'],['choice','Pilihan']];
 const uses=[['all','Semua proyek'],['item','Barang'],['service','Jasa'],['SIPLAH','SIPLAH'],['Reguler','Reguler'],['manual','Dipilih di proyek']];
 const math=[['none','Tanpa perhitungan'],['price','Total harga jual'],['base','Nilai sebelum PPN'],['tax','PPN penjualan'],['qty','Jumlah kuantitas'],['percent','Persentase nilai jual']];
 const sources=[['proyek','Nama proyek'],['klien','Klien'],['perusahaan','Perusahaan'],['pesanan','Nomor pesanan'],['unit','Unit klien'],['kontak','Kontak'],['tanggal','Tanggal dokumen'],['total','Nilai jual'],['tahun','Tahun']];
 function base(key){
  const v=preset[key];if(!v)return null;
  return {key,name:v[0],category:v[1],body:v[2],version:1,orientation:'portrait',table:['KWP','KW','SPP','TGP'].includes(key)?'none':['SJ','BAST'].includes(key)?'qty':'price',header:true,letter:'',formula:'none',rate:0,depends:'',fields:[],optional:['SPP','KWP','KW','LKW','PO','BAPB'].includes(key),custom:key==='TGP',use:key==='TGP'?'manual':'all',active:true,signer:'',stamp:'Bawaan'}
 }
 const dbkey=s=>'workspace:'+s+':doc-config';
 function library(s=project().company){
  const d=load(dbkey(s),{});
  return {categories:{...baseCats,...d.categories},versions:d.versions||{},series:d.series||{},variables:d.variables||[],letter:d.letter||''}
 }
 function store(data,action,s=project().company){
  if(!isOwner||!project().canScope(s))return false;
  return AppData.store(dbkey(s),data,action,'Templat & nomor')
 }
 const menuKeys=s=>[...new Set([...Object.keys(preset),...Object.keys(library(s).versions)])];
 function archive(key,s=project().company){
  if(!Object.hasOwn(preset,key)&&!Object.hasOwn(library(s).versions,key))return [];
  return [...(preset[key]?[base(key)]:[]),...library(s).versions[key]||[]]
 }
 function spec(key,s=project().company,n){const a=archive(key,s);return (n&&a.find(x=>x.version===n))||a.at(-1)}
 const list=s=>menuKeys(s).map(k=>spec(k,s)).filter(x=>x&&(x.key!=='PO'||project().buy));
 function applies(p,t){
  if(p.drafts[t.key]||p.issued[t.key]||p.versions[t.key]?.length)return true;
  if(!t.active||p.disabledDocs?.includes(t.key))return false;
  const service=p.items.length>0&&p.items.every(x=>x.service);
  return t.use==='all'||t.use===p.channel||t.use===(service?'service':'item')||t.use==='manual'&&p.enabledDocs?.includes(t.key)
 }
 const choiceList=p=>list(p.scope).filter(t=>t.custom&&t.active&&(t.category!=='cost'||project().buy));
 function plan(p,rows){
  const J=project(),lib=library(p.scope);
  Object.assign(J.groups,lib.categories);
  const out=[];
  for(const t of list(p.scope)){
   J.titles[t.key]=t.name;
   if(t.custom&&(t.category!=='cost'||J.buy)&&applies(p,t))rows.push([t.key,t.category,'generate','',t.optional])
  }
  for(const row of rows){
   const [key,group,kind,reason,optional]=row;
   const t=spec(key,p.scope);
   if(!t){out.push(row);continue}
   if(!applies(p,t))continue;
   const dep=t.depends&&!J.done(p,t.depends)?'Menunggu '+(spec(t.depends,p.scope)?.name||J.titles[t.depends]||t.depends):'';
   const orderedDirect=key==='PNW'&&!!optional&&!p.pack?.types?.includes('PNW');
   out.push([key,t.category||group,kind,reason||dep,orderedDirect||!!t.optional])
  }
  return out
 }
 function variables(p,e){
  return {proyek:p.name,klien:p.buyer,perusahaan:project().companies[p.scope].name,pesanan:p.order||'',unit:p.unit||'',kontak:p.pic||'',tanggal:dateID(e.date),total:rp(project().total(p)),tahun:e.date?.slice(0,4)||'',...p.shared||{}}
 }
 function tokens(t){return [...String(t.body||'').matchAll(/\{([a-zA-Z0-9_-]+)\}/g)].map(x=>x[1])}
 function expand(str,p,e){
  const vars=variables(p,e);
  return String(str||'').replace(/\{([a-zA-Z0-9_-]+)\}/g,(_,k)=>Object.hasOwn(vars,k)&&vars[k]!==''?String(vars[k]):'…')
 }
 function missingVars(p,t,e){
  const vars=variables(p,e);return [...new Set(tokens({...t,body:e?.body||t?.body}))].filter(k=>!vars[k]);
 }
 function calc(p,t,d){
  if(!t||t.formula==='none')return '';
  const v=d.totalPrice;
  return ({price:()=>rp(v),base:()=>rp(d.figures.base),tax:()=>rp(d.figures.tax),qty:()=>fmt(sum(d.entries,x=>Math.round(x.n*1000))/1000),
   percent:()=>rp(Number((BigInt(v)*BigInt(Math.round(t.rate*100))+5000n)/10000n))})[t.formula]?.()||''
 }
 function signature(p,key,e){
  const c=project().companies[p.scope],t=spec(key,p.scope),data=LJ.docData(p,key,e),config=library(p.scope),stamp=LJ.stamp(c,key);
  const ref={company:[c.name,c.code,c.office,stamp.name,stamp.post,c.logo?.name,c.logo?.data?.length,config.letter],project:[p.name,p.buyer,p.unit,p.order,p.pic,p.tax],target:data.target,template:t?.version,details:p.facts||{},shared:Object.fromEntries(tokens({...t,body:e?.body||t?.body}).filter(k=>!['tanggal','tahun'].includes(k)).map(k=>[k,variables(p,e)[k]||''])),items:data.entries.map(r=>[r.name,r.n,r.unit,r.price,r.spec]),amount:data.totalPrice};
  if(key==='BAST')ref.receive=[p.receiver,p.receivedAt];
  if(['INV','NOTA','KWP','SPP','KW','LKW'].includes(key))ref.payment=[data.inv?.id,data.inv?.date,data.inv?.bankText||c.banks?.filter(x=>x.active&&x.id===data.inv?.bank).map(LJ.bankName)[0],data.inv?.tax,...key==='KWP'?[data.pay?.id,data.pay?.date,data.pay?.cash,data.pay?.method,data.pay?.ref]:[]];
  if(t?.depends)ref.dependency=project().version(p,t.depends)?.stamp||p.proofs[t.depends]?.id||p.issued[t.depends]||'';
  return JSON.stringify(ref)
 }
 function change(p,k,e){
  if(!e?.sourceStamp)return [];
  const now=JSON.parse(signature(p,k,e)),before=JSON.parse(e.sourceStamp);
  const labels={company:'Identitas perusahaan',project:'Data proyek',target:'Penerima',template:'Versi templat',details:'Rincian proyek',shared:'Variabel bersama',items:'Barang & harga',amount:'Nilai',receive:'Penerimaan',payment:'Tagihan atau pembayaran',dependency:'Dokumen acuan'};
  return Object.keys(now).filter(n=>JSON.stringify(now[n])!==JSON.stringify(before[n])).map(k=>labels[k]||k)
 }
 // Compare only displayable supplier fields. Never expose raw snapshots, attachments, IDs or hidden cost records.
 function compare(p,k,before,next=null){
  const J=project();
  if(!p||!J.canScope(p.scope)||p.scope!==J.company||!J.buy&&(k==='PO'||spec(k,p.scope)?.category==='cost')||!before?.sourceStamp)return [];
  let a,z;
  try{a=JSON.parse(before.sourceStamp);z=JSON.parse(next?.sourceStamp||signature(p,k,before))}catch{return []}
  const rows=[],format=v=>v===undefined||v===null||v===''?'–':typeof v==='number'?fmt(v):typeof v==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(v)&&Ranges.valid(v)?dateID(v):String(v);
  const add=(label,prev,after,cash=false)=>{
   const show=v=>cash&&Number.isFinite(v)?rp(v):format(v);
   if(show(prev)!==show(after))rows.push([label,show(prev),show(after)])
  };
  const group=(key,labels)=>labels.forEach((name,i)=>{if(name)add(name,a[key]?.[i],z[key]?.[i],key==='payment'&&i===6)});
  group('company',['Perusahaan','Kode perusahaan','Alamat perusahaan','Penanda tangan perusahaan','Jabatan','Logo',null,'Kop surat']);
  if(a.company?.[6]!==z.company?.[6]&&a.company?.[5]===z.company?.[5])add('Logo',a.company?.[6]?'Versi lama':'–',z.company?.[6]?'Versi terbaru':'–');
  group('project',['Nama proyek','Klien','Unit','Pesanan klien','Narahubung','Pajak']);
  if(a.target!==a.project?.[1]||z.target!==z.project?.[1])add('Penerima',a.target,z.target);
  add('Versi templat',a.template,z.template);
  group('receive',['Penerima barang','Tanggal penerimaan']);
  group('payment',['Tagihan','Tanggal tagihan','Rekening','Faktur pajak','Pembayaran','Tanggal pembayaran','Uang masuk','Metode','Referensi']);
  const details={location:'Lokasi pekerjaan',source:'Sumber dana',year:'Tahun anggaran',account:'Kode rekening / MAK',period:'Waktu penyerahan',ref:'Nomor permintaan',request:'Tanggal permintaan',sip:'Kode pesanan SIPLAH',va:'Virtual account',members:'Tim pemeriksa'};
  for(const [key,title] of [['ppk','PPK'],['treasurer','Bendahara'],['receiver','Penerima'],['team','Pemeriksa']]){
   details[key]=title;details[key+'Post']='Jabatan '+title;details[key+'Nip']='NIP '+title
  }
  for(const [key,name] of Object.entries(details))add(name,a.details?.[key],z.details?.[key]);
  const vars=library(p.scope).variables;
  for(const x of vars)add(x.name,a.shared?.[x.key],z.shared?.[x.key]);
  for(let i=0;i<Math.max(a.items?.length||0,z.items?.length||0);i++){
   ['Barang atau jasa','Jumlah','Satuan','Harga satuan','Spesifikasi'].forEach((name,j)=>add(name+' · '+(i+1),a.items?.[i]?.[j],z.items?.[i]?.[j],j===3))
  }
  add('Nilai',a.amount,z.amount,true);
  if(a.dependency!==z.dependency)add('Dokumen acuan',a.dependency?'Versi sebelumnya':'–',z.dependency?'Versi baru':'–');
  if(next){
   const keys={date:'Tanggal dokumen',place:'Tempat',address:'Alamat',term:'Masa berlaku',contact:'Kontak',position:'Jabatan kontak',sign:'Penanda tangan',post:'Jabatan',notes:'Catatan',body:'Isi dokumen',due:'Jatuh tempo',file:'Lampiran'};
   for(const e of [before,next])for(const x of spec(k,p.scope,e.templateVersion)?.fields||[])keys[x.id]=x.name;
   for(const [key,title] of Object.entries(keys))add(title,before[key],next[key])
  }
  return rows
 }
 function init(p,k,e){
  const t=spec(k,p.scope,e.templateVersion);if(!t)return e;
  const draft=p.drafts[k];
  if(!draft||!Object.hasOwn(draft,'body'))e.body=t.body;
  if(!draft?.sign&&t.signer){const s=(project().companies[p.scope].signers||[]).find(z=>z.id===t.signer&&z.active);if(s){e.sign=s.name;e.post=s.post}}
  e.templateVersion=t.version;e.orientation=t.orientation;
  if(!e.sourceStamp)e.sourceStamp=signature(p,k,e);
  for(const x of t.fields)if(e[x.id]==null)e[x.id]=x.initial||'';
  return e
 }
 function fields(p,k,e){
  const t=spec(k,p.scope,e.templateVersion);
  return (t?.fields||[]).map(x=>[x.id,x.name,{required:x.required,optional:!x.required,type:['date','number'].includes(x.type)?x.type:'text',area:x.type==='long',limit:260,...x.type==='choice'?{options:[['','Pilih'],...x.options.map(n=>[n,n])]}:{}}])
 }
 function flag(p,k){
  const d=p.drafts[k],v=project().version(p,k),e=d||v?.fields;
  if(!e||!['generate','joint'].includes(k==='BAST'?'joint':spec(k,p.scope)?'generate':''))return '';
  const stale=change(p,k,e);
  return stale.length?d?'Data berubah':'Sumber berubah':''
 }
 function refresh(p,key,e){
  const old=spec(key,p.scope,e.templateVersion),next=spec(key,p.scope);
  if(!next)return;
  const a=project().companies[p.scope],z=a.signers?.find(s=>s.id===next.signer&&s.active)||LJ.stamp(a,key);
  if(!old||e.body===old.body)e.body=next.body;
  e.sign=z.name;e.post=z.post;
  if(key==='BAST'){e.contact=p.facts?.receiver||p.receiver||p.pic||e.contact;e.position=p.facts?.receiverPost||e.position}
  e.templateVersion=next.version;e.orientation=next.orientation;
  for(const x of next.fields)if(e[x.id]==null)e[x.id]=x.initial||'';
  e.sourceStamp=signature(p,key,e)
 }

 // The register is a projection of immutable issue records, including canceled versions. Previews never increment it.
 const defaultFormat='LJ/{usaha}/{jenis}/{tahun}/{urut}';
 function series(key,s=project().company){
  const options=library(s).series;
  return {format:defaultFormat,first:1,digits:5,cycle:'year',slot:key,...options['*']||{},...options[key]||{}}
 }
 // Q-18. The receipt owns the number. Only a verifiable attachment shares it.
 function paired(p,v){
  const a=v?.receiptParent,parent=a&&p.versions.KW?.[a.index];
  return !!(a&&a.key==='KW'&&a.versionId&&parent&&parent.versionId===a.versionId&&
   a.number===parent.number&&a.number===v.number&&parent.sourceId===a.sourceId&&a.sourceId===v.sourceId)
 }
 function entries(scope=project().company,fresh=false,internal=false,withAttachments=false){
  const J=project();if(!J.canScope(scope))return [];
  const projects=fresh?load('records',J.source):J.source,output=[];
  for(const p of projects.filter(x=>x.scope===scope)){
   const keys=new Set([...Object.keys(p.issued),...Object.keys(p.versions),...(p.retired||[]).map(x=>x.k)]);
   for(const k of keys){
    if((k==='PO'&&!J.buy&&!internal)||['ORDER','TAX','RCV','BAPB'].includes(k))continue;
    const versions=p.versions[k]||[];
    const add=(number,version,index,voided,old)=>{
     if(!number||k==='LKW'&&paired(p,version)&&!withAttachments)return;
     const attachmentCount=k==='KW'&&version?(p.versions.LKW||[]).filter(v=>paired(p,v)&&v.receiptParent.index===index).length:0;
     const year=(/\/(20\d\d)\//.exec(number)?.[1]||version?.date?.slice(0,4)||p.date.slice(0,4));
     output.push({p,k,number,year,attachmentCount,date:version?.date||p.invoiceDate||p.createdAt||p.date,index,rev:index+1||1,seq:version?.series?.seq||Number(number.match(/(\d+)$/)?.[1]||0),slot:version?.series?.slot||k,voided,old,title:spec(k,p.scope,version?.fields?.templateVersion)?.name||J.titles[k]||k,version})
    };
    for(const [i,v] of versions.entries())add(v.number,v,i,v.void,versions.slice(i+1).some(x=>x.number===v.number));
    if(p.issued[k]&&!versions.some(v=>v.number===p.issued[k]))add(p.issued[k],null,-1,'',false);
    for(const a of p.retired||[])if(a.k===k&&!versions.some(v=>v.number===a.ref))add(a.ref,null,-1,a.reason,false)
   }
  }
  return output
 }
 const normalized=x=>norm(x).replace(/\s+/g,'');
 const duplicate=(number,s,rows)=>!!number&&(rows||entries(s,true,true)).some(x=>normalized(x.number)===normalized(number));
 function allocation(p,k,e,rule=series(k,p.scope),test=false){
  if(k==='LKW')return {number:'',error:'Lampiran diterbitkan bersama kuitansi.',conflict:true};
  const yy=e.date.slice(0,4),mm=e.date.slice(5,7),J=project(),reg=entries(p.scope,!test,true);
  const pool=reg.filter(t=>(rule.slot==='*'||t.slot===rule.slot||t.k===k)&&(rule.cycle==='year'?t.year===yy:true));
  const seq=Math.max(rule.first,...pool.map(t=>t.seq+1));
  const tags={usaha:J.companies[p.scope].code,jenis:k,tahun:yy,bulan:mm,urut:String(seq).padStart(rule.digits,'0')};
  const number=rule.format.replace(/\{([a-z]+)\}/g,(_,n)=>tags[n]||'');
  return {number,seq,year:yy,slot:rule.slot,format:rule.format,conflict:duplicate(number,p.scope,reg)}
 }
 function validate(p,k,e){
  const def=spec(k,p.scope,e.templateVersion);
  if(!def)return 'Templat tidak tersedia untuk perusahaan ini.';
  if(change(p,k,e).length)return 'Tinjau dan perbarui sumber sebelum menerbitkan dokumen.';
  if(def.fields.some(f=>f.required&&!String(e[f.id]??'').trim()))return 'Lengkapi isian templat.';
  if(missingVars(p,def,e).length)return 'Lengkapi variabel yang dirujuk di Data proyek.';
  if(def.depends&&!project().done(p,def.depends))return 'Lengkapi dokumen acuan terlebih dahulu.';
  if(def.custom&&def.table!=='none'&&!p.items.length)return 'Lengkapi barang dan harga di Data proyek.';
  return ''
 }
 function heading(p,e,k){
  const c=project().companies[p.scope],t=spec(k,p.scope,e.templateVersion);
  return t?.letter||library(p.scope).letter||[c.phone,c.email].filter(Boolean).join(' · ')||'Perdagangan dan jasa'
 }
 return {paired,signature,compare,archive,library,store,spec,list,baseCats,inputs,uses,math,sources,variables,choiceList,applies,plan,tokens,expand,calc,change,init,fields,flag,refresh,validate,missingVars,series,defaultFormat,entries,duplicate,allocation,heading}
})();
