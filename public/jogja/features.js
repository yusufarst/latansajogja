'use strict';
// Supplier workspace, backed by Laravel transactions.
const LJ=(()=>{
 const J=AppData.project,W=Warehouse,{form,end,option,numeric,button,body,attachment,code,today,minor,round}=Tools;
 const s=(k,d=[])=>load('workspace:'+J.company+':'+k,d),set=(k,v,m,a)=>AppData.store('workspace:'+J.company+':'+k,v,m,a);
 const ro=p=>!!p?.closed||J.companies[p?.scope||J.company]?.active===false;
 const reason=(key='reason',label='Alasan')=>field(key,label,'',{area:true,full:true,required:true,note:'Sekurang-kurangnya 10 karakter.'});
 const explain=(title,info,fn,label='Batalkan',danger=true)=>form(title,h`<div class="full">${info}</div>${reason()}`,(v,d)=>{
  if(v.reason.trim().length<10)return warn('Lengkapi alasan sedikitnya 10 karakter.',d);
  return fn(v.reason.trim(),d)
 },{danger,label,back:'Kembali'});
 const list=(arr,x)=>arr.map(a=>[a.id,x(a)]);
 const commit=(p,kind,data,target)=>Bridge.projectChange(p,kind,data,target);
 const e=(x,act,label,ic='edit')=>button(label,act,x,ic);
 const ref=(p,key,action,opts={})=>B(action,J.url(p,'dok/'+key),'file',opts.kind||'t',{small:true,...opts});
 const num=(v,price)=>round(Math.round(v*1000),price);
 const plus=(date,n)=>{const d=new Date(date+'T12:00:00Z');d.setUTCDate(d.getUTCDate()+Number(n));return d.toISOString().slice(0,10)};
 const valid=(id,fallback='')=>/^[A-Za-z][A-Za-z0-9-]*$/.test(id)?id:fallback;
 const stamp=(doc,k)=>{const a=doc.signers||[];return a.find(x=>x.active&&x.keys?.includes(k))||a.find(x=>x.active&&x.main)||{name:doc.signer,post:doc.post}};
 const bank=c=>(c.banks||[]).find(x=>x.main&&x.active);
 const rate=(p,d)=>J.companies[p.scope]?.taxes?.filter(t=>t.start<=(d||datestring())).at(-1)||{rate:0,numer:1,denom:1,pkp:false};
 const calc=(p,items=p.items,date)=>{
  const z=rate(p,date),v=sum(items,t=>num(+t.n,+t.price)),b=BigInt,percent=b(Math.round(z.rate*100)),mul=b(z.numer),div=b(z.denom);
  const ratio=(n,d)=>Number((n+(z.down?0n:d/2n))/d);
  if(p.tax==='Tanpa PPN'||!z.pkp)return {value:v,dpp:0,tax:0,base:v};
  const inc=p.tax==='Sudah termasuk PPN',base=inc?ratio(b(v)*div*10000n,div*10000n+percent*mul):v,dpp=ratio(b(base)*mul,div),tax=ratio(b(dpp)*percent,10000n);
  return {value:v+(inc?0:tax),dpp,tax,base:inc?v-tax:v}
 };
function persist(k,delta){if(!isOwner)return;return Bridge.company(k,delta)}
 const paramsOf=(t,k)=>t.office||t.name?[[t.code,t.office],['Direktur',t.signer],['Status',t.active===false?'Nonaktif':'Aktif']]:[];
 const files=(x,k)=>h`<div class="stack">${x.logo?h`<img src="${x.logo.data}" alt="Logo" class="company-logo">`:''}${(x.docs||[]).map((f,i)=>h`<div class="row"><span class="grow clip">${f.kind} · ${f.name}</span>${button('Lihat','co-view',k+':'+i,'eye')}</div>`)}</div>`;
 const coHeader=(x,k)=>h`${B('Ubah identitas','co-edit','edit','',{small:true,data:{id:k}})}${more('co-menu',k,'Kelola '+x.name)}`;
 const str=(a)=>a.map(x=>[x,x]);
 AppData.companyView=()=>{
  if(!isOwner)return denied();
  const keys=Object.keys(J.companies),k=Object.hasOwn(J.companies,path[2])?path[2]:null,c=J.companies[k];
  if(!c)return bodyCard(tbl(keys,[
    col('Perusahaan',k=>J.companies[k].name,{head:true,sub:k=>J.companies[k].office}),col('Kode',k=>J.companies[k].code),
    col('Penanda tangan',k=>J.companies[k].signer,{p:2}),col('Status',k=>J.companies[k].active===false?st('Nonaktif','netral'):st('Aktif','ok'),{stat:true}),
    col('',k=>h`<div class="row">${B('Buka','#pengaturan/perusahaan/'+k,null,'t',{small:true})}${more('co-menu',k,'Kelola '+J.companies[k].name)}</div>`,{acts:true,w:'116px'})
  ],{caption:'Perusahaan',href:k=>'#pengaturan/perusahaan/'+k}));
  const group=(isBank)=>{
   const values=isBank?(c.banks||[]):signers(c),key=isBank?'bank':'sign';
   return card(isBank?'Rekening bank':'Penanda tangan',tbl(values,[
    col(isBank?'Bank':'Nama',x=>x.name,{head:true,sub:x=>isBank?x.number:x.post}),col(isBank?'Atas nama':'Jenis dokumen',x=>isBank?x.holder:x.keys?.join(', ')||'Semua'),
    col('Status',x=>!x.active?st('Nonaktif','netral'):x.main?st('Utama','ok'):'Aktif',{stat:true}),
    col('',x=>e(k+':'+x.id,'co-'+key,'Ubah'),{acts:true})
   ],{empty:empty('Belum ada rekening')}),{acts:e(k,'co-'+key,'Tambah','plus'),flush:true})
  };
  return body(B('Semua perusahaan','#pengaturan/perusahaan','arrow-left','t',{small:true}),
   card(c.name,facts([...paramsOf(c,k),['NPWP',c.npwp||'–'],['Email',c.email||'–'],['Telepon',c.phone||'–']]),{acts:coHeader(c,k)}),
   AppData.letterheadPreview?.(c,k)||'',group(true),group(false),
   card('Pajak',tbl([...(c.taxes||[])].reverse(),[col('Berlaku sejak',x=>dateID(x.start),{head:true}),col('Status',x=>x.pkp?'PKP':'Non-PKP'),col('Tarif',x=>fmt(x.rate)+'%'),col('Faktor DPP',x=>x.numer+'/'+x.denom),col('Pembulatan',x=>x.down?'Ke bawah':'Terdekat',{p:2})],{caption:'Riwayat pajak',empty:empty('Belum ada pengaturan pajak')}),{flush:true,acts:e(k,'co-tax','Tambah versi','plus')}),
   card('Aturan dokumen',facts([['Jatuh tempo',(c.days??14)+' hari'],['Masa penawaran',(c.valid??30)+' hari'],['Ketentuan',c.terms||'–'],['Pesanan',c.po||'Surat Pesanan'],['Stok negatif',c.negative?'Diizinkan':'Diblokir']]),{acts:e(k,'co-rules','Ubah')}),
   card('Logo dan dokumen perusahaan',files(c,k),{acts:h`${e(k,'co-logo','Logo','image')}${e(k,'co-file','Unggah','upload')}`,foot:h`${B('Tanda tangan dan stempel','co-stamp','sign','t',{small:true,data:{id:k}})}`}))
 };
 const signers=c=>c.signers||[{id:'main',name:c.signer,post:c.post,active:true,main:true}];
 openWith('co-menu',(b,{id})=>{const c=J.companies[id];if(!c||!isOwner)return;
  pop(b,menu([['#pengaturan/perusahaan/'+id,'Lihat pengaturan','building'],['co-edit','Ubah identitas','edit',id],['co-select','Pilih perusahaan','swap',id],'-',['co-active',c.active===false?'Aktifkan':'Nonaktifkan','pause-circle',id]]),{align:'end'})});
 on('co-select',(b,{id})=>J.switchScope(id,'beranda'));
 function companyEditor(id){
  const x=J.companies[id]||{},locked=J.source.some(p=>p.scope===id)||x.locked;
  form(id?'Identitas perusahaan':'Tambah perusahaan',h`${field('name','Nama badan usaha',x.name,{required:true,full:true})}${field('code','Kode',x.code,{required:true,readonly:locked,limit:6,note:'2–6 huruf atau angka.'})}${field('npwp','NPWP',x.npwp,{mode:'numeric',limit:16,optional:true})}${option('legalForm','Bentuk usaha',str(boot.state.legalForms),x.legalForm||'PT')}${field('city','Kota',x.city,{limit:100,optional:true})}${field('office','Alamat',x.office,{required:true,area:true,full:true})}${field('email','Email',x.email,{type:'email',optional:true})}${field('phone','Telepon',x.phone,{optional:true})}${!id?h`${field('signer','Penanda tangan','',{required:true})}${field('post','Jabatan','Direktur',{required:true})}`:''}`,(v,d)=>{
   v.code=v.code.trim().toUpperCase();
   if(!/^[A-Z][A-Z0-9]{1,5}$/.test(v.code)||Object.entries(J.companies).some(([k,t])=>k!==id&&(t.code===v.code||t.past?.includes(v.code)))||(locked&&x.code!==v.code))return warn('Kode harus unik dan diawali huruf.',d);
   if(v.npwp&&!/^\d{15,16}$/.test(v.npwp))return warn('NPWP harus terdiri dari 15 atau 16 digit.',d);
   persist(id||'co-'+unique().slice(0,8),{...v,past:[...new Set([...(x.past||[]),x.code,v.code].filter(Boolean))]},id?'Identitas diperbarui.':'Perusahaan ditambahkan.',d)
  })
 }
 on('company-new',()=>AppData.privateAction(()=>companyEditor('')));on('co-edit',(b,{id})=>AppData.privateAction(()=>companyEditor(id)));
 on('co-active',(b,{id})=>AppData.privateAction(()=>{const c=J.companies[id],active=c.active===false;if(!active&&Object.values(J.companies).filter(x=>x.active!==false).length===1)return tell('Sisakan satu perusahaan aktif.','warn');
  confirmAction(active?'Aktifkan perusahaan?':'Nonaktifkan perusahaan?',active?c.name:'Arsip tetap tersedia. Transaksi baru dinonaktifkan.',active?'Aktifkan':'Nonaktifkan',()=>{persist(id,{active},active?'Perusahaan aktif.':'Perusahaan nonaktif.');if(!active&&id===J.company)J.switchScope(Object.keys(J.companies).find(k=>J.companies[k].active!==false),'pengaturan/perusahaan')},!active)
 }));
 for(const key of ['bank','sign'])on('co-'+key,(b,{id})=>AppData.privateAction(()=>{
  const [k,n]=id.split(':'),c=J.companies[k],bank=key==='bank',prop=bank?'banks':'signers',a=bank?c.banks||[]:signers(c),x=a.find(t=>t.id===n)||{};
  form(bank?'Rekening bank':'Penanda tangan',h`${field('name',bank?'Bank':'Nama',x.name,{required:true})}${bank?h`${field('number','Nomor rekening',x.number,{required:true,mode:'numeric'})}${field('holder','Atas nama',x.holder||c.name,{required:true,full:true})}`:h`${field('post','Jabatan',x.post,{required:true})}<div class="full">${Object.keys(J.titles).filter(v=>!['RCV','ORDER','TAX'].includes(v)).map(v=>choice('for-'+v,v,x.keys?.includes(v)))} </div>`}${choice('main','Utama',x.main||!a.length)}${choice('active','Aktif',x.active!==false)}`,(v,d)=>{
   if(bank&&!/^\d{1,30}$/.test(v.number))return warn('Nomor rekening hanya berisi angka.',d);
   const y={id:n||unique(),name:v.name,post:v.post,holder:v.holder,number:v.number,main:!!v.main,active:!!v.active,keys:Object.keys(J.titles).filter(t=>v['for-'+t])};
   const rows=[...a.filter(a=>a.id!==n).map(a=>({...a,main:y.main?false:a.main,keys:a.keys?.filter(k=>!y.keys.includes(k))})),y];
   if(rows.filter(x=>x.main&&x.active).length!==1||y.main&&!y.active)return warn('Pilih tepat satu data utama yang aktif.',d);
   const main=rows.find(t=>t.main);persist(k,{[prop]:rows,...!bank?{signer:main.name,post:main.post}:{}},'Perubahan disimpan.',d)
  })
 }));
 on('co-tax',(b,{id})=>AppData.privateAction(()=>{
  const c=J.companies[id],list=c.taxes||[],last=[...J.source.filter(p=>p.scope===id).flatMap(p=>[...Object.values(p.versions).flat().map(v=>v.doc?.date||v.date||v.data?.date),...Object.keys(p.issued).length?[p.date]:[]]),list.at(-1)?.start].filter(Boolean).sort().at(-1),latest=list.at(-1);
  form('Versi pengaturan pajak',h`${field('start','Tanggal berlaku',!last||datestring()>last?datestring():plus(last,1),{type:'date',required:true,min:last?plus(last,1):undefined})}${numeric('rate','Tarif (%)',latest?.rate??0,0,{max:100,step:0.01})}${numeric('numer','Pembilang DPP',latest?.numer??1,1,{max:10000})}${numeric('denom','Penyebut DPP',latest?.denom??1,1,{max:10000})}${option('round','Pembulatan',[['up','Terdekat'],['down','Ke bawah']],latest?.down?'down':'up')}${choice('pkp','Pengusaha kena pajak',!!latest?.pkp)}`,(v,d)=>{
   if(last&&v.start<=last)return warn('Pilih tanggal setelah '+dateID(last)+'.',d);
   confirmAction('Simpan pajak mulai '+dateID(v.start)+'?','Dokumen final tetap memakai perhitungan semula.','Simpan pajak',()=>persist(id,{taxes:[...list,{start:v.start,pkp:!!v.pkp,rate:+v.rate,numer:+v.numer,denom:+v.denom,down:v.round==='down'}]},'Versi pajak disimpan.',d))
  })
 }));
 on('co-rules',(b,{id})=>AppData.privateAction(()=>{
  const c=J.companies[id];form('Aturan dokumen',h`${field('terms','Ketentuan pembayaran',c.terms,{area:true,full:true,limit:500})}${numeric('days','Jatuh tempo (hari)',c.days??14,0,{max:365})}${numeric('valid','Masa penawaran (hari)',c.valid??30,1,{max:365})}${option('po','Judul PO',str(['Surat Pesanan','Purchase Order']),c.po)}${choice('negative','Izinkan stok negatif',c.negative)}`,(v,d)=>persist(id,{terms:v.terms,days:+v.days,valid:+v.valid,po:v.po,negative:!!v.negative},'Aturan disimpan.',d))
 }));
 on('co-stamp',()=>modal('Tanda tangan dan stempel',banner('info','Gambar tidak diizinkan','Persetujuan penggunaan gambar tanda tangan dan stempel belum diberikan.'),closeBtn('Tutup')));
 on('co-view',(b,{id})=>{if(isOwner){const [k,i]=id.split(':');Tools.showFile(J.companies[k].docs[i])}});
 for(const key of ['logo','file'])on('co-'+key,(b,{id})=>AppData.privateAction(()=>{
  const logo=key==='logo',c=J.companies[id];
  form(logo?'Logo perusahaan':'Dokumen perusahaan',h`${logo?'':option('kind','Jenis dokumen',str(['NPWP','NIB','Dokumen perusahaan']))}${attachment('upload',logo?'Logo':'Berkas',logo?'image/jpeg,image/png,image/webp':undefined,true)}`,async(v,d,f)=>{
   const z=f.elements.upload.files[0];if(logo&&(!z.type.startsWith('image/')||z.size>2097152))return warn('Pilih PNG, JPG, atau WebP hingga 2 MB.',d);
   const fl=await Tools.file(z,true);if(logo)fl.data=await new Promise((ok,no)=>{const r=new FileReader();r.onload=()=>ok(r.result);r.onerror=no;r.readAsDataURL(z)});
   persist(id,logo?{logo:fl}:{docs:[{...fl,kind:v.kind},...c.docs||[]]},'Berkas disimpan di server.',d)
  },{label:'Unggah'})
 }));
 return {J,W,s,set,ro,list,commit,reason,explain,num,ref,plus,stamp,bank,rate,calc,str,valid}
})();

(()=>{
 const {J,W,s,set,ro,str,list}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end}=Tools;
 const get=(key,scope=J.company)=>key==='barang'?W.items():load('workspace:'+scope+':'+key,[]);
const store=(key,x,log,scope=J.company)=>{Bridge.master(key,x);return false};
 const labels={klien:'Klien',pemasok:'Supplier',barang:'Barang & jasa'},sub={klien:'klien',pemasok:'supplier',barang:'barang atau jasa'};
 let state='active',q='',prior='',city='',scanned='';
 const codes=x=>[x.sku,x.bc,...x.codes||[]].filter(Boolean);
 const tagged=(text,id='')=>W.items().find(x=>x.id!==id&&codes(x).some(t=>norm(t)===norm(text)));
 const plain=x=>x.active===false?st('Nonaktif','netral'):st('Aktif','ok');
 function table(key){
  const goods=key==='barang',search=norm(q),a=get(key),filtered=a.filter(t=>state==='all'||(state==='active'?(t.active!==false):t.active===false)).filter(t=>norm([t.name,t.kind,t.phone,t.city,t.spec,t.address,t.email,...codes(t)].join(' ')).includes(search));
  const unknown=goods&&search&&scanned===q&&!tagged(q),none=unknown?empty('Kode belum dikenal',q+' · Tidak ada yang dibuat otomatis.',ro()?null:h`${button('Tautkan ke barang','master-attach','','link')}${button('Tambah barang','master-edit','','plus','p')}`,'scan'):empty('Tidak ada '+sub[key],'Ubah filter atau tambahkan data.',ro()?null:B('Tambah '+sub[key],'master-edit','plus'),'search');
  const link=t=>'#'+key+'/'+t.id;
  const pic=x=>x.image?IB('image','Lihat foto '+x.name,'master-photo',{data:{id:x.id},small:true}):'';
  const requested=Number(new URLSearchParams(location.search).get('halaman')||1),size=25;
  const pages=Math.ceil(filtered.length/size),pageNo=q?1:Math.max(1,Math.min(pages,Number.isInteger(requested)?requested:1)),start=(pageNo-1)*size;
  const visible=q?filtered:filtered.slice(start,start+size);
  const url=n=>{const x=new URL(location.href);x.searchParams.set('halaman',n);return x.pathname+x.search+x.hash};
  const table=tbl(visible,[col(goods?'Barang atau jasa':'Nama',x=>goods&&x.image?h`<span class="row"><img width="32" height="32" class="thumb" src="${x.image.data}" alt="">${x.name}</span>`:x.name,{head:true,sub:x=>goods?x.sku+' · '+(x.service?'Jasa':x.unit):x.address||x.city||'–'}),
   goods?col('Harga jual',x=>amount(x.price),{r:true,w:'160px'}):col('Telepon',x=>x.phone||x.contacts?.find(t=>t.active)?.phone||'–',{p:2}),
   goods?col('Stok',x=>x.service||x.track===false?'–':fmt(x.stock)+' '+x.unit,{r:true,p:2,w:'120px'}):col('Narahubung',x=>x.contact||x.contacts?.find(t=>t.active)?.name||'–',{p:2}),
   col('Status',plain,{stat:true,w:'116px'}),col('',x=>h`<div class="row">${pic(x)}${B('Buka',link(x),null,'t',{small:true})}${more('master-menu',x.id,'Kelola '+x.name)}</div>`,{w:'141px',acts:true})],{...window.JogjaLabels.selection(key),caption:labels[key],href:link,empty:none,offset:start});
  return pages<=1||q?table:h`${table}<nav class="bar" aria-label="Halaman daftar">${pageNo>1?h`<a class="btn" href="${url(pageNo-1)}">Sebelumnya</a>`:''}<span class="grow">Halaman ${pageNo} dari ${pages}</span>${pageNo<pages?h`<a class="btn" href="${url(pageNo+1)}">Berikutnya</a>`:''}</nav>`
 }
 function detail(key,x){
  const goods=key==='barang',cust=key==='klien',scope=J.company;
  const related=J.projects().filter(p=>cust?p.buyer===x.name:goods?p.items.some(a=>x.id===a.itemId||x.name===a.name):p.buys?.some(a=>a.supplier===x.name));
  const part=(type,title)=>card(title,tbl(x[type]||[],[col('Nama',c=>c.name,{head:true,sub:c=>c.post||c.address}),col(type==='units'?'Kota':'Nomor telepon',c=>c.city||c.phone||'–'),type==='contacts'&&col('Unit',c=>c.unit||'–',{p:2}),col('Status',plain,{stat:true}),col('',c=>button('Ubah','contact-edit',type+':'+c.id,'edit'),{acts:true})],{empty:empty('Belum ada '+title.toLowerCase())}),{flush:true,acts:ro()?'':button('Tambah','contact-edit',type,'plus')});
  const detail=goods?[['Kode produk',x.sku],['Barcode',[x.bc,...x.codes||[]].filter(Boolean).join(', ')||'–'],['Spesifikasi',x.spec||'–'],['Satuan',x.unit],['Harga jual',amount(x.price)],['Stok',x.service||x.track===false?'Tidak dilacak':fmt(x.stock)+' '+x.unit]]:[['Alamat',x.address||'–'],['Kota',x.city||'–'],['NPWP',x.npwp||'–'],['Telepon',x.phone||'–'],['Email',x.email||'–']];
  return page(x.name,h`${head(x.name,{crumb:crumb([[labels[key],'#'+key],[x.name]]),acts:h`${ro()?'':button('Ubah','master-edit',x.id,'edit','p')}${more('master-menu',x.id)}`})}${body(card(labels[key],h`${x.image?h`<button type="button" class="img-link" data-act="master-photo" data-id="${x.id}"><img class="thumb" width="110" height="110" src="${x.image.data}" alt="Foto ${x.name}"></button>`:''}${facts([...detail,['Status',plain(x)]])}`,{acts:goods?button('Cetak label','master-label',x.id,'print'):''}),
  cust?part('units','Unit'):'',cust?part('contacts','Kontak'):'',
  card('Proyek terkait',tbl(related,[col('Proyek',t=>t.name,{head:true,sub:t=>t.id}),col('Tahap',t=>J.phase(t)),col('Nilai',t=>amount(J.total(t)),{r:true})],{href:t=>J.url(t),empty:empty('Belum ada proyek terkait')}),{flush:true,acts:cust&&x.active&&!ro()?button('Buat proyek','client-start',x.id,'plus'):''}))}`,'klien')
 }
 function active(x){if(ro())return;const key=path[0],enabled=x.active===false;
  confirmAction((enabled?'Aktifkan ':'Nonaktifkan ')+sub[key]+'?',x.name,enabled?'Aktifkan':'Nonaktifkan',()=>{if(!store(key,{...x,active:enabled},'Mengubah status '+sub[key]))return;repaint();tell('Status disimpan.')},!enabled)
 }
 openWith('master-menu',(b,{id})=>{const key=path[0],x=get(key).find(t=>t.id===id);if(x)pop(b,menu([['#'+key+'/'+x.id,'Lihat rincian','eye'],!ro()&&['master-edit','Ubah','edit',id],key==='barang'&&['master-label','Cetak label','print',id],!ro()&&['master-state',x.active===false?'Aktifkan':'Nonaktifkan','pause-circle',id]]),{align:'end'})});
 on('master-state',(b,{id})=>{const x=get(path[0]).find(t=>t.id===id);if(x)active(x)});
 on('label-new-master',(_,{code})=>{if(!ro())product({bc:code})});
 on('master-label',(b,{id})=>{const x=W.product(id);if(x)Tools.label(x,codes(x))});on('master-photo',(b,{id})=>Tools.showFile(W.product(id)?.image));
 on('master-client',(_,d)=>{const x=get('klien').find(z=>z.id===d.id);if(x&&!ro())customer('klien',x)});
 function customer(key,x){
  const a=get(key),cust=key==='klien';
  form((x.id?'Ubah ':'Tambah ')+sub[key],h`${field('name','Nama '+sub[key],x.name,{required:true,full:true})}${cust?option('kind','Jenis',str(['Perusahaan','Sekolah','Universitas','Instansi','Perorangan','Lainnya']),x.kind):field('contact','Narahubung',x.contact)}${field('npwp','NPWP',x.npwp,{mode:'numeric',limit:16,optional:true})}${field('address','Alamat',x.address,{full:true,area:true})}${field('city','Kota',x.city)}${field('phone','Telepon',x.phone)}${field('email','Email',x.email,{type:'email',full:true})}`,(v,d)=>{
   if(v.npwp&&!/^\d{1,16}$/.test(v.npwp))return warn('NPWP hanya berisi angka.',d);
   const next=()=>{const y={active:true,...x,...v,id:x.id||unique(),name:v.name.trim()};if(store(key,y,'Menyimpan '+sub[key])){
    if(x.id&&cust&&x.name!==y.name){for(const p of J.projects())if(p.buyer===x.name&&!ro(p)&&!p.billed)p.buyer=y.name;J.persist()}
    end(d,labels[key]+' disimpan.',path[1]?'#'+key+'/'+y.id:null)}};
   if(a.some(t=>t.id!==x.id&&norm(v.name)===norm(t.name)))return confirmAction('Nama sudah tercatat','Periksa kembali sebelum menyimpan nama yang sama.','Tetap simpan',next);next()
  })
 }
 on('contact-edit',(b,{id})=>{
  if(ro())return;
  const [type,n]=id.split(':'),x=get('klien').find(t=>t.id===path[1]),unit=type==='units',rows=x[type]||[],c=rows.find(t=>t.id===n)||{},tags=['PIC','PPK','Bendahara','Penerima','Pemeriksa'];
  form((n?'Ubah ':'Tambah ')+(unit?'unit':'kontak'),h`${field('name','Nama',c.name,{required:true,full:true})}${unit?h`${field('address','Alamat',c.address)}${field('city','Kota',c.city)}`:h`${field('post','Jabatan',c.post)}${field('nip','NIP',c.nip,{mode:'numeric',limit:18})}${field('phone','Telepon',c.phone)}${field('email','Email',c.email,{type:'email'})}${field('unit','Unit',c.unit,{options:['',...x.units?.filter(u=>u.active).map(u=>u.name)||[]],full:true})}<div class="full row">${tags.map(t=>choice('t'+t,t,c.tags?.includes(t)))}</div>`}${choice('active','Aktif',c.active!==false)}`,(v,d)=>{
   if(v.nip&&!/^\d{18}$/.test(v.nip))return warn('NIP harus 18 angka.',d);const t={...v,active:!!v.active,id:c.id||unique(),tags:tags.filter(k=>v['t'+k])};
   return Bridge.unit(x,type,t)
  })
 });
 const sku=()=>{let v=W.items().length+1;while(tagged('P'+String(v).padStart(6,'0')))v++;return 'P'+String(v).padStart(6,'0')};
 const bcOk=(code)=>/^[ -~]{1,64}$/.test(code);
 on('master-attach',(_,data)=>{if(ro())return;const items=W.items().filter(t=>t.active!==false);
  if(!items.length)return tell('Tambahkan barang terlebih dahulu.','warn');
  form('Tautkan barcode',h`${field('barcode','Barcode',data?.code||q,{required:true,limit:64})}${option('item','Barang',list(items,t=>t.sku+' · '+t.name))}`,(v,d)=>{
   v.barcode=v.barcode.trim();
   const conflict=tagged(v.barcode);
   if(!bcOk(v.barcode)||conflict)return markField($('[name=barcode]',d),conflict?'Sudah dipakai oleh '+conflict.name+' ('+conflict.sku+').':'Masukkan 1–64 karakter yang dapat dicetak.');
   const x=W.product(v.item);if(x)Bridge.master('barang',{...x,codes:[...x.codes||[],v.barcode]},'#barang/'+x.id)
  },{label:'Tautkan'})
 });
 function product(x){
  let image=x.image||null;
  const d=form(x.id?'Ubah barang atau jasa':'Tambah barang atau jasa',h`${field('name','Nama',x.name,{required:true,full:true})}${option('kind','Jenis',str(['Barang','Jasa']),x.service?'Jasa':'Barang')}${field('unit','Satuan',x.unit||'unit',{required:true})}${field('sku','Kode produk',x.sku,{ph:'Otomatis',limit:64})}${numeric('price','Harga jual (Rp)',x.price||0)}${field('bc','Barcode',[x.bc,...x.codes||[]].filter(Boolean).join('\n')||(!x.id&&q&&!tagged(q)?q:''),{area:true,rows:2,full:true,note:'Satu kode per baris, hingga 64 karakter.'})}${field('spec','Spesifikasi',x.spec,{area:true,rows:2,full:true})}${numeric('min','Stok minimum',x.min||0)}${choice('track','Lacak stok',!x.service&&x.track!==false)}<div class="full" id="img-choice"></div>${attachment('image',image?'Ganti foto':'Pilih foto','image/png,image/jpeg,image/webp')}${matchMedia('(pointer: coarse)').matches?attachment('capture','Ambil foto','image/*',false,true):''}`,(v,d)=>{
   const service=v.kind==='Jasa',track=!service&&!!v.track,skuCode=v.sku.trim()||sku();
   const skuInput=$('[name=sku]',d),bcInput=$('[name=bc]',d),rows=v.bc.split(/\r?\n/),barcode=[],seen=new Map([[norm(skuCode),'kode produk']]);
   const existing=tagged(skuCode,x.id);
   if(existing||!bcOk(skuCode))return markField(skuInput,existing?'Kode produk sudah dipakai oleh '+existing.name+' ('+existing.sku+').':'Gunakan 1–64 karakter ASCII yang dapat dicetak.');
   let offset=0;
   for(const [index,raw] of rows.entries()){
    const value=raw.trim();
    if(value){
     const old=tagged(value,x.id),dup=seen.get(norm(value));
     const why=!bcOk(value)?'Gunakan 1–64 karakter ASCII yang dapat dicetak.':old?'Sudah dipakai oleh '+old.name+' ('+old.sku+').':dup?'Sama dengan '+dup+'.':'';
     if(why){
      markField(bcInput,'Baris '+(index+1)+'. '+why);bcInput.setSelectionRange(offset,offset+raw.length);return
     }
     seen.set(norm(value),'barcode baris '+(index+1));barcode.push(value)
    }
    offset+=raw.length+1
   }
   if(!track&&x.stock)return warn('Saldo stok harus nol untuk menonaktifkan pelacakan.',d);
   if(d.dataset.reading)return warn('Tunggu sampai foto siap.',d);
   const y={id:unique(),active:true,stock:0,value:0,cost:0,...x,name:v.name.trim(),unit:v.unit.trim(),sku:skuCode,bc:barcode[0]||'',codes:barcode.slice(1),spec:v.spec.trim(),price:+v.price,service,track,min:+v.min,image};
   if(store('barang',y)){AppData.log('Menyimpan '+y.sku,'Data master');q='';end(d,'Barang atau jasa disimpan.')}
  },{width:638});
  const kind=$('[name=kind]',d),tracked=$('[name=track]',d),update=()=>{tracked.disabled=kind.value==='Jasa';if(tracked.disabled)tracked.checked=false;else if(!x.id)tracked.checked=true};
  kind.onchange=update;update();
  const input=$('[name=bc]',d),tags=document.createElement('div');
  tags.className='row-w';tags.setAttribute('aria-live','polite');input.after(tags);
  const paint=()=>{tags.replaceChildren(...input.value.trim().split(/\r?\n/).filter(Boolean).map(code=>{const el=document.createElement('span');el.className='tag';el.textContent=code.trim();return el}))};
  paint();input.addEventListener('blur',paint);
  input.addEventListener('keydown',e=>{
   if(e.key!=='Enter'&&!(e.key==='Tab'&&load('personal:device',{}).scanner==='Tab'))return;
   if(e.isComposing||input.selectionStart!==input.value.length)return;
   const lines=input.value.split(/\r?\n/),value=lines.pop().trim();if(!value)return;
   e.preventDefault();
   const old=tagged(value,x.id),dup=lines.some(k=>norm(k)===norm(value))||norm(value)===norm($('[name=sku]',d).value);
   input.value=lines.length?lines.join('\n')+'\n':'';
   if(old||dup||!bcOk(value)){
    paint();markField(input,old?'Kode sudah dipakai '+old.name:dup?'Kode ini sudah tercantum.':'Gunakan 1–64 karakter ASCII yang dapat dicetak.');return
   }
   clearField(input);input.value+=value+'\n';paint()
  });
  const draw=()=>{const div=$('#img-choice',d);div.innerHTML=String(h`<div class="row">${image?h`<img class="thumb" width="64" height="64" alt="Foto barang" src="${image.data}">`:''}${image&&image!==x.image?h`<span role="status">Foto baru siap</span>`:''}${image?button(image!==x.image?'Batalkan foto baru':'Hapus foto','image-change','','x'):x.image?button('Urungkan hapus','image-change','','undo'):''}</div>`);const btn=$('button',div);if(btn)btn.onclick=()=>{image=image&&image===x.image?null:x.image||null;for(const f of $$('input[type=file]',d))f.value='';draw()}};
  draw();for(const inp of $$('input[type=file]',d))inp.onchange=async()=>{if(inp.files[0]){d.dataset.reading='1';try{if(!inp.files[0].type.startsWith('image/'))throw {};image=await Tools.file(inp.files[0],true,true);draw()}catch{warn('Pilih JPG, PNG atau WebP yang dapat dibuka.',d)}finally{delete d.dataset.reading}}}
 }
 on('master-edit',(b,{id})=>{if(ro())return;const key=path[0],x=get(key).find(t=>t.id===id)||{};return key==='barang'?product(x):customer(key,x)});
 on('master-import',()=>{
  if(ro()||!AppData.authorized('import'))return;
  return Bridge.importData(path[0])
 });

 AppData.register('klien pemasok barang',id=>{
  const k=path[0];if(prior!==k){
   const endpoint={klien:'/clients',barang:'/products',pemasok:'/suppliers'}[k];
   q=!prior&&location.pathname===endpoint?new URLSearchParams(location.search).get('q')||'':'';
   state='active';prior=k;scanned=''
  }
  if(id){const t=get(k).find(t=>t.id===id);return t?detail(k,t):denied()}
  const names=Object.entries(labels).map(([n,title])=>[n,title,null,'#'+n]);
  const top=head('Data master',{tabs:tabs(names,k),acts:ro()?'':B('Tambah '+sub[k],'master-edit','plus','p')});
  return page('Data master',h`${top}${bodyCard(h`<div id="md-table">${table(k)}</div>`,bar(h`${find(k==='barang'?'Cari nama, kode atau barcode':'Cari '+sub[k],'md-find',q)}${pick('md-state','Status',[['active','Aktif'],['all','Semua'],['off','Nonaktif']],state)}`,!ro()&&AppData.authorized('import')?B('Impor','master-import','upload'):''))}`,'klien')
 });
 AppData.lookups.push(()=>Object.keys(labels).flatMap(k=>get(k).map(x=>({group:labels[k],label:x.name,sub:x.sku||x.city||'',terms:codes(x).join(' '),icon:k==='barang'?'package':'users',href:'#'+k+'/'+x.id}))));
 AppData.steps.push(()=>{
  const search=$('#md-find');if(search){
   const draw=()=>$('#md-table').innerHTML=String(table(path[0]));
   search.oninput=()=>{scanned='';q=search.value;draw()};$('#md-state').onchange=e=>{state=e.target.value;draw()};
   if(path[0]==='barang'){
    const cfg=load('personal:device',{});if(cfg.scannerAttached)search.inputMode='none';
    search.onkeydown=e=>{
     if(e.isComposing||!['Enter',cfg.scanner].includes(e.key)||!search.value.trim())return;
     e.preventDefault();const t=tagged(search.value);if(t)go('barang/'+t.id);else{scanned=q;draw()}
    }
   }
  }
  if($('#setup'))bindClient($('#setup'))
 });
 // Only handle an unfocused scanner burst on the product list. A form or a dialog owns all its own keys.
 let burst='',lastKey=0;
 document.addEventListener('keydown',e=>{
  const scan=$('#md-find');if(!scan||path[0]!=='barang'||e.target!==document.body||e.ctrlKey||e.metaKey||e.altKey||e.isComposing||e.defaultPrevented||$('dialog[open]')){burst='';return}
  const cfg=load('personal:device',{}),now=performance.now();
  if(now-lastKey>(+cfg.gapMs||50))burst='';lastKey=now;
  if(e.key.length===1){burst=burst.length>=64?'':burst+e.key;return}
  const text=burst.trim();burst='';
  if(text.length<3||!['Enter',cfg.scanner].includes(e.key))return;
  e.preventDefault();scan.value=text;scan.dispatchEvent(new Event('input',{bubbles:true}));
  const hit=tagged(text);if(hit)go('barang/'+hit.id);else{scanned=text;$('#md-table').innerHTML=String(table('barang'));scan.select()}
 });
 function suggestions(input,a,id){
  if(!input)return;let el=$('#'+id,input.form);
  if(!el){el=document.createElement('datalist');el.id=id;input.after(el)}
  el.replaceChildren(...a.filter(Boolean).map(x=>{const o=document.createElement('option');o.value=x;return o}));input.setAttribute('list',id)
 }
 function bindClient(form){
  const x=$('[name=buyer]',form);if(!x)return;
  const scope=$('[name=company]',form),unit=$('[name=unit]',form),pic=$('[name=pic]',form);
  const clients=()=>get('klien',scope?.value||J.company).filter(t=>t.active);
  const draw=()=>{const c=clients().find(t=>norm(t.name)===norm(x.value));
   suggestions(x,clients().map(t=>t.name),'client-list');
   suggestions(unit,c?.units?.filter(t=>t.active).map(t=>t.name)||[],'unit-list');suggestions(pic,c?.contacts?.filter(t=>t.active).map(t=>t.name)||[],'pic-list')};
  draw();x.addEventListener('input',draw);scope?.addEventListener('change',draw)
 }
 function bindItem(d,p,x){
  const form=$('form',d),name=form.elements.name,rows=(p.scope===J.company?W.items():load('workspace:goods',[]).filter(t=>t.org===p.scope)).filter(t=>t.active);
  suggestions(name,rows.map(t=>t.name),'item-list');name.placeholder='Nama, kode produk, atau barcode';
  const resolve=()=>{const t=rows.find(t=>norm(t.name)===norm(name.value)||codes(t).some(v=>norm(v)===norm(name.value)));if(!t)return;
   name.value=t.name;for(const [k,v] of Object.entries({spec:t.spec,unit:t.unit,price:t.price}))form.elements[k].value=v??''};
  name.addEventListener('change',resolve);name.addEventListener('input',()=>{if(rows.some(x=>norm(x.name)===norm(name.value)))resolve()});
  name.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();resolve();form.elements.n.focus()}})
 }
function capture(p,v){const x=get('klien',p.scope).find(t=>norm(t.name)===norm(v.buyer||p.buyer));return !x||x.active||warn('Klien nonaktif. Pilih klien aktif.')}
 function linkItem(p,v){
  const t=(p.scope===J.company?W.items():load('workspace:goods',[]).filter(t=>t.org===p.scope)).find(t=>t.active&&norm(t.name)===norm(v.name));
  if(t)Object.assign(v,{itemId:t.id,service:t.service,tracked:!t.service&&t.track!==false});
  return v
 }
 on('client-start',(b,{id})=>{const x=get('klien').find(t=>t.id===id);if(x)J.startClient(x.name)});
 Object.assign(LJ,{get,bindClient,bindItem,linkItem,capture,tagged,newProduct:bc=>product({bc})});
})();

(()=>{
 const {J,W,s,set,ro,str,list,commit,ref,explain}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end}=Tools;
 const reason=msg=>tell(msg,'warn');
 const test=p=>[
  !p.order&&'Catat pesanan klien.',
  !p.items.length&&'Isi barang dan harga.',
  p.items.length&&(LJ.remaining?LJ.remaining(p).some(t=>t.q>0)||p.deliveries?.some(d=>d.status==='sent'):p.delivery!=='received')&&'Selesaikan seluruh pengiriman atau serah terima.',
  ...J.plan(p).items.filter(x=>!x.optional&&!x.done).map(x=>'Lengkapi '+x.name+'.'),
  p.billed<J.total(p)&&'Nilai tagihan belum mencakup proyek.',
  (p.paid||0)<(p.billed||0)&&'Selesaikan piutang.',
  (p.invoices||[]).some(x=>x.status==='draft')&&'Periksa draf tagihan.'
 ].filter(Boolean);
 const control=p=>button('Status proyek','cycle',p.id,'check-circle');
 on('cycle',(b,{id})=>{
  const p=J.findProject(id);if(!p)return;
  const checks=test(p),closed=!!p.closed,blocked=p.billed||p.paid;
  const detail=body(facts([['Proyek',p.name],['Status',p.closed||(p.order?'Berjalan':'Penawaran')],['Alasan',p.explanation||'–']]),!closed&&checks.length?h`<ul>${checks.map(t=>h`<li>${t}</li>`)}</ul>`:'',!closed&&blocked?banner('info','Pembatalan dibatasi','Ada tagihan final atau pembayaran aktif.'):'');
  modal('Status proyek',detail,h`${closeBtn('Tutup')}${!closed&&!blocked?button('Batalkan proyek','cancel-project',id,null,'d'):''}${!closed&&p.order&&(!checks.length||isOwner)?button(checks.length?'Selesaikan dengan catatan':'Selesaikan','finish-project',id,'check','p'):closed&&p.closed!=='Batal'&&isOwner?button('Buka kembali','reactivate',id,'undo','p'):''}`)
 });
 const status=(p,key,msg)=>commit(p,'status',{key,msg},J.url(p,'data'));
 on('finish-project',(b,{id})=>{const p=J.findProject(id);if(!p||!p.order||ro(p))return;
  if(test(p).length){if(!isOwner)return;return explain('Selesaikan dengan catatan',p.name,(reason,d)=>status(p,'Selesai dengan catatan',reason,d),'Selesaikan',false)}
  confirmAction('Selesaikan proyek?',p.name,'Selesaikan',()=>status(p,'Selesai',''))
 });
 on('reactivate',(b,{id})=>{const p=J.findProject(id);if(isOwner&&p?.closed&&p.closed!=='Batal')confirmAction('Buka kembali proyek?',p.name,'Buka kembali',()=>status(p,'',''))});
 on('cancel-project',(b,{id})=>{const p=J.findProject(id);if(!p||ro(p)||p.paid||p.billed)return;
  explain('Batalkan proyek?',banner('warn',p.name,'Draf terbuka akan dihapus. Riwayat tetap tersimpan.'),(why,d)=>status(p,'Batal',why,d),'Batalkan proyek')
 });
 const entries=[['location','Lokasi pekerjaan'],['source','Sumber dana'],['year','Tahun anggaran'],['account','Kode rekening / MAK'],['period','Waktu penyerahan'],['ref','Nomor permintaan'],['request','Tanggal permintaan','date'],['sip','Kode pesanan SIPLAH'],['va','Virtual account']];
 const people=[['ppk','PPK'],['treasurer','Bendahara'],['receiver','Penerima'],['team','Pemeriksa']];
 on('ref-facts',()=>{
  const p=J.current;if(!p||ro(p))return;
  const f=p.facts||{},contacts=LJ.get('klien').find(x=>x.name===p.buyer)?.contacts?.filter(x=>x.active)||[];
  const d=form('Data untuk dokumen',h`${entries.filter(([k])=>p.channel==='SIPLAH'||!['sip','va'].includes(k)).map(([k,name,type])=>field(k,name,f[k],{type,limit:k==='year'?4:150,optional:true}))}${people.map(([k,name])=>h`<div class="full">${details(name,h`${contacts.length?field(k+'Pick','Pilih kontak','',{options:[['','Isi langsung'],...list(contacts,t=>t.name)]}):''}${field(k,'Nama',f[k])}${field(k+'Post','Jabatan',f[k+'Post'])}${field(k+'Nip','NIP',f[k+'Nip'],{limit:24,mode:'numeric'})}${k==='team'?field('members','Anggota lain',f.members,{area:true}):''}`)}</div>`)}`,(v,d)=>{
   for(const [k] of people){
    v[k+'Nip']=(v[k+'Nip']||'').replace(/\s/g,'');
    if(!v[k]?.trim()&&(v[k+'Nip']||v[k+'Post']?.trim()))return warn('Nama wajib diisi bila NIP atau jabatan diisi.',d)
   }
   if(Object.keys(v).some(k=>k.endsWith('Nip')&&v[k]&&!/^\d{18}$/.test(v[k])))return warn('NIP harus 18 digit.',d);
   if(v.year&&!/^\d{4}$/.test(v.year))return warn('Periksa tahun anggaran.',d);
 return commit(p,'facts',v)
  },{width:680});
  for(const [k] of people){const input=$('[name="'+k+'Pick"]',d);if(input)input.onchange=()=>{const x=contacts.find(t=>t.id===input.value);if(x)for(const [n,v] of [[k,x.name],[k+'Post',x.post],[k+'Nip',x.nip]])$('form',d).elements[n].value=v||''}}
 });
 const attachments=(p)=>p.files||[];
 function archive(p){
  const a=attachments(p).filter(t=>t.key!=='PO'||J.buy);
  return card('Berkas masuk & arsip',tbl(a,[
   col('Berkas',x=>x.name,{head:true,sub:x=>[x.kind,x.from,x.no,x.invoiceId,x.replacedBy&&'Diganti'].filter(Boolean).join(' · ')}),col('Tanggal',x=>dateID(x.date),{p:2}),col('Dicatat oleh',x=>x.owner,{p:2}),
   col('',x=>h`<div class="row">${x.data?button('Lihat','file-open',x.id,'eye'):st('Catatan','netral')}${!ro(p)&&!x.pinned?IB('trash','Hapus unggahan','file-delete',{small:true,data:{id:x.id}}):''}</div>`,{acts:true,w:'147px'})
  ],{empty:empty('Belum ada berkas','Simpan pesanan, faktur, dan salinan yang diterima.')}),{flush:true,acts:!ro(p)?button('Unggah','archive','','upload'):''})
 }
 AppData.dataPage=p=>{
  const edit=!ro(p),f=p.facts||{},summary=entries.filter(([k])=>f[k]).map(([k,name])=>[name,f[k]]);
  return J.work(p,'data',body(h`<div class="source-cards">${card('Data proyek',h`${J.identity(p)}${facts([['Status',p.closed||(p.order?'Berjalan':'Penawaran')],['Pesanan klien',p.order||'Belum dicatat'],p.orderKind&&['Jenis pesanan',({spk:'SPK',penawaran_disetujui:'Penawaran disetujui',surat_pesanan:'Surat pesanan',pesanan_siplah:'SIPLAH',po_klien:'PO'})[p.orderKind]||p.orderKind]])}`,{acts:h`${edit?button('Ubah','edit-info',p.id,'edit'):''}${control(p)}`,foot:edit&&p.order&&!p.delivery&&!p.billed?button('Batalkan pesanan','order-cancel','','undo'):ref(p,'ORDER',p.order?'Buka pesanan':'Pesanan klien')})}${
   card('Data untuk dokumen',summary.length?facts(summary):facts([['Lokasi pekerjaan',p.unit||p.buyer],['Sumber dana',f.source||'–'],['Narahubung',p.pic||'–']]),{acts:edit?button('Ubah','ref-facts','','edit'):''})}${AppData.variableCard(p)}</div>`,J.goodsCard(p)))
 };
 on('order-cancel',()=>{
  const p=J.current;if(!p||ro(p)||p.delivery||p.billed||!p.order)return;
  confirmAction('Batalkan pesanan klien?','Berkas tetap ada di arsip. Proyek kembali ke tahap penawaran.','Batalkan pesanan',()=>{
 return Bridge.submit('DELETE','/projects/'+p.serverId+'/client-order',{},J.url(p,'data'))
  },true)
 });
 // Satu nomor per tagihan dipilih secara eksplisit. Berkas arsip tanpa tagihan tetap terpisah.
 const taxNumber=v=>String(v||'').replace(/[.\s-]/g,'');
 const taxProof=(p,t)=>{
  const matches=x=>x?.key==='TAX'&&!x.replacedBy&&(t?x.invoiceId===t.id&&(!t.taxProofId||t.taxProofId===x.id):!x.invoiceId);
  return attachments(p).find(matches)||(matches(p.proofs.TAX)?p.proofs.TAX:null)
 };
 function taxRecord(p,id=''){
  if(!p||ro(p)||p!==J.current)return;
  const invoices=LJ.final(p),find=id=>invoices.find(t=>t.id===id),initial=find(id)||(invoices.length===1?invoices[0]:null);
  const d=form('Faktur pajak',h`${invoices.length?option('invoiceId','Hubungkan ke tagihan',[['','Arsip proyek saja'],...list(invoices,t=>t.id+' · '+rp(t.amount))],initial?.id||'',{required:false,full:true}):''}
    <div id="tax-ref" class="full muted" aria-live="polite"></div>
    ${field('no','Nomor faktur pajak','',{required:true,full:true,note:'16 atau 17 digit.'})}
    <div id="tax-conflict" class="full" hidden>${choice('replaceTax','Ganti nomor pada tagihan ini dan simpan riwayat sebelumnya.')}</div>
    ${today('date','Tanggal diterima')}${field('from','Dari','Penerbit faktur',{required:true})}${field('note','Keterangan','',{optional:true,full:true})}
    ${attachment('copy','Salinan',undefined,false)}`,async(v,d,f)=>{
   const t=find(v.invoiceId),old=taxProof(p,t),no=taxNumber(v.no),prior=taxNumber(t?.tax||old?.no);
   if(v.invoiceId&&(!t||t.status!=='final'))return warn('Pilih tagihan yang masih berlaku.',d);
   if(!/^\d{16,17}$/.test(no))return markField(f.elements.no,'Nomor faktur pajak harus 16 atau 17 digit.');
   if(t&&prior&&no!==prior&&!v.replaceTax)return markField(f.elements.no,'Nomor berbeda dari tagihan. Periksa atau setujui penggantian nomor.');
 const file=f.elements.copy.files[0];
 if(t)return Bridge.submit('POST','/invoices/'+t.serverId+'/tax-invoice',{tax_invoice_number:no,file,replace_tax:!!v.replaceTax},LJ.invoiceLink(p,t));
 return commit(p,'attachment',{...v,key:'TAX',file},J.url(p,'dok/TAX'))
  },{label:'Catat'});
  const f=$('form',d).elements,msg=$('#tax-ref',d),warnBox=$('#tax-conflict',d);
  const refresh=(reset=false)=>{
   const t=find(f.invoiceId?.value),old=taxProof(p,t),prior=taxNumber(t?.tax||old?.no);
   if(reset){f.no.value=prior;f.date.value=old?.date||datestring();f.from.value=old?.from||'Penerbit faktur'}
   const mismatch=t&&prior&&taxNumber(f.no.value)!==prior;
   f.replaceTax.checked=false;f.replaceTax.disabled=warnBox.hidden=!mismatch;
   msg.textContent=t?(prior?'Nomor pada tagihan '+t.id+' · '+prior:'Nomor akan tersimpan pada tagihan yang dipilih.'):'Berkas ini hanya tersimpan di arsip proyek.';
   if(mismatch)msg.textContent+=' Nomor baru berbeda.'
  };
  if(f.invoiceId)f.invoiceId.onchange=()=>refresh(true);
  f.no.addEventListener('input',()=>refresh());refresh(true)
 }
 Object.assign(LJ,{taxNumber,taxProof,taxRecord});
 function incoming(key=''){
  const p=J.current;if(!p||ro(p))return;if(key==='TAX')return taxRecord(p);
  const order=key==='ORDER',appr=order&&!p.order&&J.done(p,'PNW'),existing=p.proofs[key];
  const d=form(order?'Catat pesanan klien':key==='BAPB'?'Catat referensi pemeriksaan':'Unggah berkas',h`${order?option('kind','Jenis',str(['Surat pesanan','SPK','Kontrak','SIPLAH','PO',...appr?['Persetujuan penawaran']:[]]),p.channel==='SIPLAH'?'SIPLAH':'Surat pesanan',{full:true}):option('kind','Jenis berkas',str(['Dokumen klien','Referensi pemeriksaan','Bukti terima','Bukti pembayaran','Lampiran pendukung','Lainnya']),undefined,{full:true})}${field('no','Nomor dokumen',existing?.no||(order?p.order||p.facts?.sip:''),{required:!!key,readonly:order&&!!p.order,optional:!key})}${today('date',order?'Tanggal pesanan':'Tanggal diterima',existing?.date||datestring())}${field('from','Dari',existing?.from||p.buyer,{required:true})}${field('note','Keterangan','',{optional:true})}<div class="fld full"><label class="flab" for="upl-copy">Salinan</label><input class="in" id="upl-copy" type="file" name="copy" accept=".pdf,image/jpeg,image/png,image/webp" data-prepare-upload${at({required:!key})}></div>`,async(v,d,f)=>{
   if(order&&v.date>datestring())return warn('Tanggal tidak boleh setelah hari ini.',d);
   if(order&&v.kind==='Persetujuan penawaran')v.no=p.issued.PNW||'PNW-'+p.id;
 const source=f.elements.copy,raw=source.files[0];
 if(d.dataset.reading||source.validity.customError)return;
 if(raw&&(!raw.size||raw.size>10485760||!['application/pdf','image/jpeg','image/png','image/webp'].includes(raw.type)))return markField(source,'Pilih PDF, JPEG, PNG, atau WebP hingga 10 MB.');
 return commit(p,order?'order':'attachment',{...v,key,file:f.elements.copy.files[0]},key?J.url(p):undefined)
  },{label:key?'Catat':'Unggah'});
  const source=$('[name=copy]',d),action=$('button[type=submit]',d),result=document.createElement('small');
  result.setAttribute('role','status');source.closest('.fld').append(result);action.disabled=!!source.required;
  let turn=0;
  source.addEventListener('change',async()=>{
   const id=++turn,raw=source.files[0];d.dataset.reading='1';action.disabled=true;source.setCustomValidity('');result.textContent='';
   try{
    if(raw&&!raw.size)throw {userMessage:'Berkas kosong. Pilih berkas lain.'};
    const copy=await Tools.prepareUpload(raw);if(turn!==id)return;
    if(copy&&copy!==raw){
     const data=new DataTransfer();data.items.add(copy);source.files=data.files;result.textContent='Ukuran foto disesuaikan menjadi '+fmt(Math.ceil(copy.size/1024))+' KB. Foto asli tetap tersimpan di perangkat.';
    }
    action.disabled=source.required&&!copy
   }catch(e){
    if(turn===id){result.textContent=e.userMessage||'Periksa foto atau berkas sebelum mengunggah.';source.setCustomValidity(result.textContent)}
   }finally{if(turn===id)delete d.dataset.reading}
  });
  if(appr)d.querySelector('[name=kind]').onchange=e=>{const yes=e.target.value==='Persetujuan penawaran',no=$('[name=no]',d);no.disabled=yes;no.required=!yes;no.value=yes?(p.issued.PNW||''):''}
 }
 on('record-file',()=>incoming(J.code));on('archive',()=>incoming());
 on('file-open',(b,{id})=>{const x=attachments(J.current).find(t=>t.id===id);if(x&&(J.buy||x.key!=='PO'))Tools.showFile(x)});
 on('file-delete',(b,{id})=>{const p=J.current,x=attachments(p).find(t=>t.id===id);
  if(!x||x.pinned||ro(p))return;confirmAction('Hapus unggahan?',x.name,'Hapus',()=>Bridge.submit('DELETE','/attachments/'+x.id),true)
 });
 on('editor-proof',()=>Tools.showFile(J.editor?.attachment));
 const locked=p=>banner('info',p.closed||'Perusahaan nonaktif',p.explanation||'Data dan riwayat tetap dapat dibaca.');
 AppData.editorPage=p=>{
  const x=J.plan(p).items.find(t=>t.key===J.code);
  if(!x)return denied();
  if(ro(p)&&!x.final)return J.work(p,'docs',body(locked(p),B('Daftar dokumen',J.url(p),'arrow-left')));
  if((x.key==='ORDER'||x.key==='TAX')&&!x.skipped){
   const v=p.proofs[x.key],order=x.key==='ORDER',file=attachments(p).find(t=>t.id===v?.id);
   if(order&&!p.order&&!p.items.length)return page(x.name,h`${head(x.name)}${empty('Isi barang dan harga terlebih dahulu.','Pesanan dapat dicatat setelah ada rincian proyek.',B('Tambah barang',J.url(p,'data/barang'),'plus','p'))}<button class="btn" type="button" disabled>Catat pesanan</button>`,'proyek');
   return page(x.name,h`${head(x.name,{crumb:crumb([['Dokumen',J.url(p)],[x.name]]),acts:ro(p)?'':B(v?'Catat versi baru':order?'Catat pesanan':x.key==='TAX'?'Catat faktur':'Catat referensi','record-file','upload','p')})}${body(card(x.name,facts([['Asal',v?.from||(order?p.buyer:'Penerbit eksternal')],['Nomor',v?.no||(order?p.order:'')||'–'],...(x.key==='TAX'?[['Tagihan',v?.invoiceId||'Arsip proyek saja']]:[]),['Tanggal',dateID(v?.date)],['Salinan',file?.data?button('Lihat berkas','file-open',file.id,'eye'):'–']]),{foot:order&&p.order&&!p.delivery&&!p.billed&&!ro(p)?button('Batalkan pesanan','order-cancel','','undo'):''}),archive(p))}`,'proyek',{project:p.id})
  }
  if(!ro(p)&&x.key==='RCV'&&p.items.every(t=>t.service)&&!x.final)return AppData.deliveryPage(p);
  if(!x.locked&&!x.skipped&&!ro(p)&&!x.final&&LJ.editorGate)return LJ.editorGate(p,x);
 };
 Object.assign(LJ,{archive,locked,checks:test});
})();

(()=>{
 const {J,W,ro,str,list,commit,ref,explain}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end,minor,round}=Tools;
 const milli=x=>Math.round(x.n*1000);
 const display={draft:'Draf',sent:'Dikirim',received:'Diterima',void:'Batal'};
 function prepare(p){return p.deliveries??=[]}
 const placed=p=>prepare(p).filter(x=>x.status!=='void');
 const receipt=p=>placed(p).filter(x=>x.status==='received');
 const net=(t,x)=>x.q-sum(t.returns?.filter(a=>!a.void)||[],a=>a.lines.find(l=>l.i===x.i)?.q||0);
 const itemsOf=t=>t.lines.map(v=>({...v,n:net(t,v)/1000})).filter(v=>v.n>0);
 const remaining=p=>p.items.map((x,i)=>({...x,i,q:milli(x)-sum(placed(p),d=>{const a=d.lines.find(x=>x.i===i);return a?net(d,a):0})}));
 const blocked=(p,t)=>t.returns.some(x=>!x.void)||(p.invoices||[]).some(x=>x.status==='final'&&x.links?.includes(t.id))||['BAST','BAPB'].some(k=>J.done(p,k)&&(!J.version(p,k)?.deliveries||J.version(p,k).deliveries.includes(t.id)));
 const total=t=>sum(t.lines,x=>round(net(t,x),x.price));
 const project=p=>{
  const a=placed(p),rec=receipt(p).at(-1);
  p.delivery=rec?'received':a.length?'sent':'';p.receiver=rec?.receiver||'';p.receivedAt=rec?.received||'';
  p.delivered=rec?.lines.length||0;
 };
 const rowCmd=(t)=>button('Buka','ship-detail',t.id);
 AppData.deliveryPage=p=>{
  const a=prepare(p),pending=remaining(p).filter(t=>t.q>0),goods=pending.some(t=>!t.service),service=pending.some(t=>t.service);
  const actions=!ro(p)?(!p.order?ref(p,'ORDER','Catat pesanan',{kind:'p'}):!p.items.length?B('Tambah barang',J.url(p,'data/barang'),'plus','p'):h`${service?button('Catat serah terima','ship-service','','check',goods?'':'p'):''}${goods?button(p.sjDraft?'Ubah draf':'Buat Surat Jalan','ship-edit','','plus','p'):''}`):'';
  const awaiting=p.sjDraft?[p.sjDraft,...a]:[...a].reverse();
  const table=tbl(awaiting,[col('Pengiriman',t=>t.service?'Serah terima jasa':t.id,{head:true,sub:t=>t.reason||t.address||t.recipient}),col('Tanggal',t=>dateID(t.date),{p:2}),col('Penerima',t=>t.receiver||t.recipient||'–',{p:2}),col('Status',t=>st(display[t.status],t.status==='received'?'ok':t.status==='sent'?'info':'netral'),{stat:true}),col('',t=>h`<div class="row">${t.status==='draft'?ref(p,'SJ','Buka draf'):t.status==='sent'&&!ro(p)?button('Konfirmasi','receive',t.id,'check'):rowCmd(t)}${more('ship-menu',t.id,'Kelola pengiriman')}</div>`,{acts:true,w:'168px'})],{empty:empty('Belum ada pengiriman',p.order?'Buat surat jalan untuk barang atau catat serah terima jasa.':'Catat pesanan klien lebih dahulu.',null,'truck')});
  const lines=tbl(remaining(p),[col('Barang atau jasa',x=>x.name,{head:true,sub:x=>x.spec}),col('Dipesan',x=>fmt(x.n)+' '+x.unit,{r:true}),col('Diserahkan',x=>fmt((milli(x)-x.q)/1000),{r:true}),col('Sisa',x=>fmt(x.q/1000),{r:true})],{empty:empty('Belum ada barang')});
  return J.work(p,'kirim',body(card('Pengiriman & serah terima',table,{acts:actions,flush:true}),card('Rincian pemenuhan',lines,{flush:true,acts:receipt(p).length?ref(p,'BAST','Buka BAST'):''})))
 };
 const lookup=id=>prepare(J.current).find(t=>t.id===id);
 openWith('ship-menu',(b,{id})=>{
  const p=J.current,t=lookup(id)||p.sjDraft;if(!t)return;const draft=t.status==='draft',rec=t.status==='received',sent=t.status==='sent',edit=!ro(p);
  pop(b,menu([draft?[J.url(p,'dok/SJ'),'Buka draf','file']:['ship-detail','Rincian','eye',id],draft&&edit&&['ship-edit','Ubah jumlah','edit',id],draft&&edit&&['ship-drop','Hapus draf','trash',id,'','',true],
   !draft&&!t.service&&t.status!=='void'&&['ship-pdf','Surat Jalan','file',id],edit&&sent&&['receive','Konfirmasi diterima','check',id],
   edit&&rec&&!t.service&&['ship-return','Catat retur','undo',id],edit&&rec&&!t.service&&['ship-unreceive','Batalkan konfirmasi','undo',id],
   edit&&(sent||rec&&t.service)&&['ship-void',t.service?'Batalkan serah terima':'Batalkan pengiriman','x',id,'','',true]]),{align:'end'})
 });
 on('ship-detail',(b,{id})=>{
  const p=J.current,t=lookup(id);if(!t)return;
  modal(t.id,body(facts([['Status',display[t.status]],['Tanggal',dateID(t.date)],['Tujuan',t.address||t.recipient],['Penerima',t.receiver||t.recipient],['Diterima',dateID(t.received)],['Catatan',t.reason||t.note||'–']]),
   tbl(t.lines,[col('Barang atau jasa',x=>x.name,{head:true,sub:x=>x.serial}),col('Jumlah',x=>fmt(x.q/1000)+' '+x.unit,{r:true}),col('Retur',x=>fmt((x.q-net(t,x))/1000),{r:true}),col('Sumber',x=>x.from==='stock'?'Stok':t.service?'Jasa':'Langsung')]),
   t.proof?button('Lihat bukti','file-open',t.proof,'eye'):'',
   (t.returns||[]).map(x=>h`<div class="row"><span class="grow"><b>${x.id}</b> · ${x.reason}<br>${dateID(x.date)} · ${x.lines.map(l=>fmt(l.q/1000)+' '+l.unit+' '+l.name).join(', ')}</span>${x.void?st('Dibatalkan','netral'):!ro(p)?button('Batalkan retur','return-void',x.id,'undo'):''}</div>`)),h`${closeBtn('Tutup')}${!ro(p)&&t.status==='sent'?button('Konfirmasi','receive',t.id,'check','p'):!ro(p)&&t.status==='received'&&!t.service?button('Catat retur','ship-return',id,'undo'):''}`,null,{width:690})
 });
 const lineEditor=(r,chosen,goods=false)=>h`<div class="full stack">${r.map(x=>{
  const a=chosen?.find(t=>t.i===x.i),tracked=goods&&x.tracked&&W.product(x.itemId);
  return h`<section class="grp"><div class="grp-h"><h2>${x.name}</h2><span class="push muted small">${fmt(x.q/1000)} ${x.unit}</span></div><div class="fg fg-a">${numeric('n'+x.i,'Jumlah ('+x.unit+')',a?a.q/1000:chosen?0:x.q/1000,0,{max:x.q/1000,step:.001})}${tracked?option('s'+x.i,'Sumber',[['stock','Dari stok · '+fmt(tracked.stock)],['direct','Langsung dari pemasok']],a?.from||'stock'):''}${goods?field('serial'+x.i,'Nomor seri',a?.serial,{optional:true,full:!!tracked}):''}</div></section>`
 })}</div>`;
 function linesFrom(source,v){
  const a=[];for(const x of source){const q=minor(v['n'+x.i]);if(q==null||q>x.q)return null;if(q)a.push({...x,n:q/1000,q,from:v['s'+x.i]||x.from||'direct',serial:v['serial'+x.i]||''})}return a.length?a:null
 }
 const deliveryKey=p=>baseKey+'delivery.'+p.scope+'.'+p.serverId;
 function edit(service){
  const p=J.current;if(!p||ro(p))return;
  if(!p.order)return go(J.url(p,'dok/ORDER'));
  const r=remaining(p).filter(x=>x.q>0&&!!x.service===service),old=service?null:p.sjDraft;
  if(!r.length)return tell('Tidak ada sisa yang harus diserahkan.','warn');
  const scan=h`<div class="full stack-s"><button class="btn" type="button" id="start-ship-scan">Isi dengan pindai</button><div hidden id="ship-scan-panel">
   <label class="find">${icon('scan')}<input id="ship-scan" class="in" placeholder="Pindai kode" aria-label="Pindai kode" autocomplete="off"></label>
   <p class="small" role="status" id="ship-scan-result"></p></div></div>`;
  const id=deliveryKey(p),stamp=JSON.stringify([p.version,old?.version,r.map(x=>[x.serverId,x.q])]);let saved;
  if(!service)try{const copy=JSON.parse(sessionStorage.getItem(id));if(copy&&copy.stamp===stamp&&Date.now()-copy.at<86400000)saved=copy.values}catch{}
  const sheet=form(service?'Serah terima jasa':old?'Ubah pengiriman':'Buat Surat Jalan',h`${today('date',service?'Tanggal serah terima':'Tanggal kirim',old?.date)}${field('recipient','Penerima',old?.recipient||p.facts?.receiver||p.pic||p.recipient,{required:true})}${!service?field('address','Alamat pengiriman',old?.address||p.facts?.location||p.destination||p.unit||LJ.get('klien').find(x=>x.name===p.buyer)?.address,{required:true,full:true}):''}${saved?h`<div class="full row"><span>Draf dipulihkan</span><button type="button" id="reset-ship" class="btn">Buang perubahan</button></div>`:''}${!service?scan:''}${lineEditor(r,old?.lines,!service)}${field('note','Catatan',old?.note,{full:true,optional:true})}${service?attachment('proof','Bukti serah terima'):''}`,async(v,d,f)=>{
   const lines=linesFrom(r,v);if(!lines)return warn('Isi jumlah sesuai sisa, sedikitnya pada satu baris.',d);
 const low=lines.find(x=>x.from==='stock'&&x.q>minor(W.product(x.itemId)?.stock||0));
   if(low)return markField(f.elements['s'+low.i],'Stok tidak cukup. '+low.name+' tersedia '+fmt(W.product(low.itemId)?.stock||0)+' '+low.unit+', perlu '+fmt(low.q/1000)+' '+low.unit+'.');
   const result=await commit(p,'delivery',{...v,service,lines,file:f.elements.proof?.files?.[0]},service?J.url(p,'kirim'):J.url(p,'dok/SJ'));
   if(!service&&result!==false)try{sessionStorage.removeItem(id)}catch{}
   return result
  },{width:690,label:service?'Catat serah terima':'Simpan draf'});
  if(service)return;
  const f=$('form',sheet),el=f.elements,scanner=$('#ship-scan',sheet),live=$('#ship-scan-result',sheet);
  if(saved){
   for(const field of f.elements)if(field.name&&typeof saved[field.name]==='string'&&field.type!=='file')field.value=saved[field.name];
   $('#reset-ship',sheet).onclick=()=>{try{sessionStorage.removeItem(id)}catch{}closeDialog(sheet,true);edit(false)};
  }
  f.addEventListener('input',e=>{
    if(e.target===scanner)return;
    try{sessionStorage.setItem(id,JSON.stringify({at:Date.now(),stamp,values:Object.fromEntries(new FormData(f))}))}catch{}
  });
  $('#start-ship-scan',sheet).onclick=e=>{
   for(const x of r)el['n'+x.i].value='0';
   e.currentTarget.hidden=true;$('#ship-scan-panel',sheet).hidden=false;scanner.focus();live.textContent='Pindai setiap barang yang dikirim.';
  };
  scanner.onkeydown=e=>{
   if(e.key!=='Enter')return;
   e.preventDefault();e.stopPropagation();
   const code=scanner.value.trim(),match=W.findProduct(code);scanner.value='';
   if(!match){live.textContent='Kode '+code+' tidak dikenal.';return}
   const choices=r.filter(x=>x.itemId===match.id),x=choices.find(x=>minor(el['n'+x.i].value)+1000<=x.q);
   if(!x){live.textContent=match.name+(choices.length?' sudah mencapai sisa yang belum dikirim.':' tidak ada di proyek ini.');return}
   const box=el['n'+x.i];box.value=String(+box.value+1);box.dispatchEvent(new Event('input',{bubbles:true}));live.textContent=x.name+' · '+box.value+' '+x.unit;
  };
 }
 on('ship-edit',()=>edit(false));on('ship-service',()=>edit(true));
 on('ship-drop',()=>{const p=J.current;if(!p.sjDraft||ro(p))return;confirmAction('Hapus draf pengiriman?',p.sjDraft.id,'Hapus draf',()=>Bridge.submit('DELETE','/deliveries/'+p.sjDraft.serverId,{},J.url(p,'kirim')),true)});
 on('receive',(b,{id})=>{
  const p=J.current,t=lookup(id)||placed(p).find(t=>t.status==='sent');
  if(!t||ro(p)||t.status!=='sent')return go(J.url(p,'kirim'));
  form('Konfirmasi diterima',h`<div class="full">Surat Jalan ${t.id}</div>${today('date','Tanggal diterima')}${field('recipient','Penerima',t.recipient,{required:true})}${attachment('proof','Foto atau bukti terima')}`,async(v,d,f)=>{
   if(v.date<t.date)return warn('Tanggal penerimaan mendahului tanggal kirim.',d);
 return Bridge.submit('POST','/deliveries/'+t.serverId+'/receipt',{received_by:v.recipient,received_date:v.date,photo:f.elements.proof.files[0]},J.url(p,'kirim'))
  },{label:'Konfirmasi'})
 });
 on('ship-unreceive',(b,{id})=>{const p=J.current,t=lookup(id);if(!t||ro(p)||t.service||t.status!=='received')return;
  if(blocked(p,t))return tell('Masih terkait dokumen final, tagihan, atau retur.','warn');
  confirmAction('Batalkan konfirmasi?',t.id+' kembali berstatus Dikirim. Bukti tetap di arsip.','Batalkan konfirmasi',()=>Bridge.submit('DELETE','/deliveries/'+t.serverId+'/receipt'))
 });
 function cancelShip(p,t){
  if(!t||ro(p)||t.status==='void')return;
  if(!t.service&&t.status!=='sent'||blocked(p,t))return tell('Batalkan konfirmasi dan selesaikan dokumen terkait dahulu.','warn');
  explain(t.service?'Batalkan serah terima?':'Batalkan pengiriman?',t.id,(why,d)=>{
 return Bridge.submit('POST','/deliveries/'+t.serverId+'/cancel',{reason:why},J.url(p,'kirim'))
  })
 }
 on('ship-void',(b,{id})=>cancelShip(J.current,lookup(id)));
 on('ship-return',(b,{id})=>{
  const p=J.current,t=lookup(id);if(!t||t.status!=='received'||t.service||ro(p))return;
  const rows=t.lines.map(x=>({...x,q:net(t,x)})).filter(x=>x.q>0);
  if(!rows.length)return tell('Semua barang sudah diretur.','warn');
  form('Catat retur',h`${today('date','Tanggal retur')}${option('why','Alasan',str(['Rusak','Salah kirim','Kelebihan kirim','Lainnya']))}${field('note','Keterangan','',{full:true})}${lineEditor(rows,[])}`,(v,d)=>{
   if(v.date<t.received||v.why==='Lainnya'&&!v.note.trim())return warn('Periksa tanggal retur dan alasan.',d);
   const lines=linesFrom(rows,v);if(!lines)return warn('Pilih jumlah barang yang dikembalikan.',d);
 return Bridge.submit('POST','/deliveries/'+t.serverId+'/returns',{client_uuid:unique(),return_date:v.date,note:v.note,
 reason:({Rusak:'damaged','Salah kirim':'wrong_item','Kelebihan kirim':'excess'})[v.why]||'other',lines:lines.map(x=>({delivery_line_id:x.lineId,quantity:(x.q/1000).toFixed(3)}))})
  },{label:'Catat retur',width:650})
 });
 on('return-void',(b,{id})=>{
  const p=J.current,t=placed(p).find(x=>x.returns.some(v=>v.id===id)),r=t?.returns.find(v=>v.id===id);if(!r||r.void||ro(p))return;
  if(r.lines.some(x=>x.q>remaining(p)[x.i].q))return warn('Barang pengganti sudah dikirim.');
 explain('Batalkan retur?',r.id,why=>Bridge.submit('POST','/returns/'+r.serverId+'/cancel',{reason:why}))
 });
 on('ship-pdf',(b,{id})=>{const p=J.current,v=p.versions.SJ?.findLast(x=>x.sourceId===id);if(v)return LJ.viewer(v,'Surat Jalan');go(J.url(p,'dok/SJ'))});
 Object.assign(LJ,{prepare,placed,receipt,remaining,net,itemsOf,cancelShip});
})();

(()=>{
 const {J,W,ro,str,list,commit,ref,explain,plus,s,set,bank,receipt,itemsOf}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end,minor,round}=Tools;
function records(p){return p.invoices??=[]}
 const final=p=>records(p).filter(x=>x.status==='final'),pending=p=>records(p).find(t=>t.status==='draft');
 const pays=t=>(t.payments||[]).filter(x=>!x.void),paid=t=>sum(pays(t),x=>x.total),balance=t=>t.amount-paid(t);
 const sync=p=>{
  const a=final(p);
  p.paid=sum(a,paid);p.billed=sum(a,x=>x.amount);p.due=a.filter(x=>balance(x)>0&&x.due).map(t=>t.due).sort()[0]||'';p.layout=pending(p)?.layout||a.at(-1)?.layout||p.layout||'INV';
 };
 const eligible=(p,old)=>receipt(p).filter(t=>!records(p).some(x=>x!==old&&x.status!=='void'&&x.links?.includes(t.id))&&itemsOf(t).length);
 const selected=p=>records(p).find(t=>t.id===p.activeInvoice&&t.status!=='void')||pending(p)||final(p).at(-1);
 const getInv=(p,id)=>records(p).find(t=>t.id===id);
 const bankName=t=>[t.name,t.number,t.holder].join(' · ');
 const banks=()=>J.org().banks?.filter(x=>x.active).map(x=>[x.id,bankName(x)])||[];
 const outstanding=p=>Math.max(0,J.total(p)-sum(final(p),x=>x.amount));
 const state=t=>t.status==='draft'?st('Draf','draf'):t.status==='void'?st('Batal','netral'):balance(t)<=0?st(balance(t)<0?'Lebih bayar':'Lunas','ok'):t.due&&t.due<datestring()?st('Jatuh tempo','bad'):paid(t)?st('Sebagian','warn'):st(t.billedAt?'Ditagihkan':'Belum ditagihkan',t.billedAt?'info':'netral');
 const getById=id=>{for(const p of J.projects()){const t=getInv(p,id);if(t)return {p,t}}return {}};
 function create(p){
  if(!p||ro(p))return;if(!p.order)return go(J.url(p,'dok/ORDER'));
  if(!p.items.length)return go(J.url(p,'data/barang'));
  const draft=pending(p),remain=outstanding(p),available=eligible(p,draft),values=J.total(p),original=final(p).length===0;
  if(!remain)return tell('Seluruh nilai sudah ditagihkan.','warn');
  const mode=[...original?['Penuh']:[], 'Termin nominal','Termin persen',...available.length?['Per pengiriman']:[]],c=J.org();
  const estimate=v=>{
   const links=v.kind==='Per pengiriman'?available.filter((t,i)=>v['select'+i]):[];
   const covered=sum(links,t=>J.figures(p,itemsOf(t)).value);
   const prior=final(p).filter(x=>x.down);
   const open=v.kind==='Per pengiriman'?Math.max(0,sum(prior,t=>t.amount)-sum(final(p),t=>t.disc||0)):0;
   const disc=Math.min(covered,open);
   const amount=v.kind==='Penuh'?values:v.kind==='Termin persen'?Math.round(values*(+v.percent||0)/100):v.kind==='Per pengiriman'?covered-disc:+v.value||0;
   return {links:links.map(t=>t.id),disc,amount,covered}
  };
  const d=form(draft?'Ubah draf tagihan':'Buat tagihan',h`<div class="full">${facts([['Nilai proyek',amount(values)],['Belum ditagihkan',amount(remain)]])}</div>${option('kind','Jenis tagihan',str(mode),draft?.kind)}${option('layout','Dokumen',[['INV','Invoice'],['NOTA','Nota']],draft?.layout||p.layout||'INV')}${today('date','Tanggal',draft?.date)}${field('due','Jatuh tempo',draft?.due||plus(datestring(),c.days??14),{type:'date',required:true})}${numeric('value','Nilai termin (Rp)',draft?.amount||remain,1,{max:remain,full:true})}${numeric('percent','Persentase dari nilai proyek',draft?.percent||25,.01,{step:.01,max:100,full:true})}<div class="full" id="invoice-down">${choice('down','Uang muka',draft?.down)}</div><div class="full stack-s" id="inv-ship">${available.map((x,i)=>choice('select'+i,x.id+' · '+rp(J.figures(p,itemsOf(x)).value),draft?.links?.includes(x.id)??true))}</div>${banks().length?option('bank','Rekening perusahaan',banks(),draft?.bank||bank(c)?.id,{full:true}):h`<p class="full muted">Tambahkan rekening bank di Pengaturan perusahaan sebelum menerbitkan Invoice.</p>`}${field('note','Keterangan',draft?.note,{optional:true,full:true})}<div class="full" id="inv-estimate"></div>`,(v,d)=>{
   const next=estimate(v);
   if(v.kind==='Per pengiriman'&&!next.links.length)return warn('Pilih pengiriman yang telah diterima.',d);
   if(!Number.isSafeInteger(next.amount)||next.amount<=0||next.amount>remain)return warn('Nilai harus positif dan tidak melebihi '+rp(remain)+'.',d);
   if(v.due<v.date)return warn('Jatuh tempo mendahului tanggal tagihan.',d);
   const t={id:draft?.id||code('TG'),kind:v.kind,layout:v.layout,amount:next.amount,disc:next.disc,links:next.links,percent:+v.percent||0,down:!!v.down&&v.kind.startsWith('Termin'),bank:v.bank,date:v.date,due:v.due,note:v.note,status:'draft',payments:[]};
 return commit(p,'invoice',{...t,draft},J.url(p,'dok/'+t.layout))
  },{label:'Simpan draf',width:654});
  const f=$('form',d),el=f.elements;
  function show(){
   const mode=el.kind.value;
   for(const key of ['value','percent']){const hidden=(key==='value'?mode!=='Termin nominal':mode!=='Termin persen');el[key].disabled=hidden;el[key].closest('.fld').hidden=hidden}
   $('#inv-ship',d).hidden=mode!=='Per pengiriman';$('#invoice-down',d).hidden=!mode.startsWith('Termin');
   const n=estimate(Object.fromEntries(new FormData(f))),invalid=mode==='Termin persen'&&(+el.percent.value<.01||+el.percent.value>100);
   el.percent.setCustomValidity(invalid?'Persentase termin antara 0,01 dan 100.':'');
   $('button[type=submit]',f).disabled=invalid||!Number.isSafeInteger(n.amount)||n.amount<=0||n.amount>remain;
   if(invalid){$('#inv-estimate',d).textContent='Persentase termin antara 0,01 dan 100.';return}
   $('#inv-estimate',d).innerHTML=String(facts([...(n.disc?[['Nilai pengiriman',amount(n.covered)],['Dikurangi uang muka',amount(n.disc)]]:[]),['Tagihan',amount(n.amount)]]))
  }
  f.addEventListener('input',show);show()
 }
 on('inv-new',()=>create(J.current));
 on('inv-remove',()=>{const p=J.current,t=pending(p);if(!t||ro(p))return;
  confirmAction('Hapus draf tagihan?',t.id,'Hapus draf',()=>Bridge.submit('DELETE','/invoices/'+t.serverId,{},J.url(p,'tagihan')),true)
 });
 on('inv-billed',(b,{id})=>{
  const {p,t}=getById(id);if(!p||ro(p)||t.status!=='final')return;
  if(t.billedAt){
   if(pays(t).length)return warn('Masih ada pembayaran aktif.');
   return confirmAction('Batalkan tanda ditagihkan?',t.id,'Batalkan tanda',()=>Bridge.submit('DELETE','/invoices/'+t.serverId+'/billing'))
  }
  form('Tandai sudah ditagihkan',h`${today('date','Tanggal penagihan')}${field('due','Jatuh tempo',plus(datestring(),J.org().days??14),{type:'date',required:true})}`,(v,d)=>{if(v.due<v.date)return warn('Jatuh tempo mendahului tanggal penagihan.',d);return Bridge.submit('POST','/invoices/'+t.serverId+'/billing',{billed_date:v.date,due_date:v.due})})
 });
 on('inv-file-tax',(b,{id})=>{
  const {p,t}=getById(id);if(!p||p!==J.current||ro(p)||t.status!=='final'||p.tax==='Tanpa PPN')return;
  if(b.closest('dialog'))closeDialog(b.closest('dialog'),true);
  LJ.taxRecord(p,t.id)
 });
 on('inv-tax',(b,{id})=>{
  const {p,t}=getById(id);if(!p||ro(p)||t.status!=='final'||p.tax==='Tanpa PPN')return;
  const proof=LJ.taxProof(p,t),free=LJ.taxProof(p),prior=t.tax||proof?.no||'';
  const d=form('Faktur pajak',h`${field('no','Nomor faktur pajak',prior,{full:true,optional:!proof,readonly:!!proof,note:proof?'Nomor mengikuti berkas terhubung.':'16 atau 17 digit. Kosongkan untuk menghapus.'})}
    ${!proof&&free?h`<div class="full">${choice('linkTax','Gunakan faktur dari arsip proyek · '+free.no)}</div>`:''}
    <div class="full">${button(proof?'Ganti berkas faktur':'Catat berkas faktur','inv-file-tax',t.id,'upload')}</div>`,(v,d,f)=>{
   const no=LJ.taxNumber(v.no);if(no&&!/^\d{16,17}$/.test(no))return markField(f.elements.no,'Nomor faktur pajak terdiri dari 16 atau 17 digit.');
   if(proof&&no!==LJ.taxNumber(proof.no))return markField(f.elements.no,'Nomor mengikuti berkas terhubung.');
   if(!proof&&free&&v.linkTax){
    if(no!==LJ.taxNumber(free.no))return markField(f.elements.no,'Nomor berbeda dari arsip proyek.');
 }
 return Bridge.submit('POST','/invoices/'+t.serverId+'/tax-invoice',{tax_invoice_number:no,replace_tax:!!t.tax&&t.tax!==no,attachment_id:v.linkTax?free?.id:null})
  });
  const el=$('form',d).elements;if(el.linkTax)el.linkTax.onchange=()=>{el.no.value=el.linkTax.checked?free.no:prior;el.no.readOnly=el.linkTax.checked}
 });
 function assign(p,e,k){
  const t=pending(p);if(e.revision)return true;
  if(!t||t.layout!==k||t.amount>outstanding(p)||t.amount<=0||!p.order)return warn('Periksa draf dan sisa tagihan.');
  if(e.due<e.date)return warn('Periksa tanggal jatuh tempo.');
  t.status='final';t.date=e.date;t.due=e.due;t.basis=p.tax==='Tanpa PPN'?t.amount:LJ.calc({...p,tax:'Sudah termasuk PPN'},[{n:1,price:t.amount}],t.date).base;t.frozenTax=p.tax;t.bankText=banks().find(v=>v[0]===t.bank)?.[1];sync(p);return true
 }
 const invoiceLink=(p,t)=>J.url(p,'tagihan/'+encodeURIComponent(t.id));
 const payDetail=(t,opening=false)=>{
  const rows=t.payments||[];
  return tbl(rows,[col('Tanggal',x=>dateID(x.date),{head:true,sub:x=>[x.method,...x.deductions.map(z=>z.kind),x.void].filter(Boolean).join(' · ')}),col('Uang masuk',x=>amount(x.cash),{r:true}),col('Potongan',x=>amount(x.total-x.cash),{r:true,p:2}),col('Status',x=>x.void?st('Batal','netral'):st('Tercatat','ok'),{stat:true}),col('',x=>h`<div class="row">${!opening&&!x.void&&x.cash>0?button('Kuitansi','pay-slip',x.id,'receipt'):''}${more('pay-actions',x.id,'Rincian pembayaran')}</div>`,{acts:true,w:'165px'})],{empty:empty('Belum ada pembayaran')})
 };
 function invPanel(p,t){
  const client=t.status==='final',active=!ro(p)&&client,open=active&&balance(t)>0;
  return J.work(p,'tagihan',body(B('Semua tagihan proyek',J.url(p,'tagihan'),'arrow-left','t',{small:true}),
   card(t.id,facts([['Dokumen',J.titles[t.layout]],['Jenis',t.kind],['Status',state(t)],['Nilai',amount(t.amount)],['Ditagihkan',dateID(t.billedAt)],['Jatuh tempo',dateID(t.due)],['Dibayar dan dipotong',amount(paid(t))],['Sisa',amount(balance(t))],['Faktur pajak',t.tax||'–'],...(LJ.taxProof(p,t)?.data?[['Berkas faktur',button('Lihat berkas','file-open',t.taxProofId,'eye')]]:[])]),{acts:h`${open?button('Catat pembayaran','payment',t.id,'plus','p'):''}${more('inv-actions',t.id)}`,foot:client?button('Lihat salinan','inv-view',t.id,'file'):t.status==='draft'?ref(p,t.layout,'Buka draf'):''}),
   card('Pembayaran',payDetail(t),{flush:true,acts:isOwner&&open&&t.billedAt?button('Hapuskan sisa','writeoff',t.id,'undo'):''})))
 }
 AppData.billingPage=p=>{
  const rows=records(p),t=path[3]?getInv(p,decodeURIComponent(path.slice(3).join('/'))):null;if(t)return invPanel(p,t);
  const remain=outstanding(p),amt=sum(final(p),x=>x.amount),paidSum=sum(final(p),paid),due=final(p).find(t=>balance(t)>0),draft=pending(p);
  const action=!ro(p)?!p.order?ref(p,'ORDER','Catat pesanan',{kind:'p'}):h`${remain>0?button(draft?'Ubah draf':'Buat tagihan','inv-new','','plus',due?'':'p'):''}${due?button('Catat pembayaran','payment',due.id,'plus','p'):''}`:'';
  return J.work(p,'tagihan',body(card('Tagihan & pembayaran',facts([['Nilai proyek',amount(J.total(p))],['Tagihan final',amount(amt)],['Uang masuk',amount(sum(final(p),x=>sum(pays(x),y=>y.cash)))],['Dibayar dan dipotong',amount(paidSum)],['Sisa piutang',amount(amt-paidSum)],['Belum ditagihkan',amount(remain)]]),{acts:action}),
   card('Daftar tagihan',tbl(rows,[col('Tagihan',x=>x.id,{head:true,sub:x=>x.kind+(x.kind==='Termin persen'?' ('+fmt(x.percent)+'%)':'')+' · '+J.titles[x.layout]}),col('Jatuh tempo',x=>dateID(x.due),{p:2}),col('Nilai',x=>amount(x.amount),{r:true}),col('Status',state,{stat:true}),col('',x=>h`<div class="row">${B('Buka',invoiceLink(p,x),null,'t',{small:true})}${more('inv-actions',x.id,'Kelola tagihan')}</div>`,{acts:true,w:'120px'})],{href:x=>invoiceLink(p,x),empty:empty('Belum ada tagihan','Pilih penuh, termin, atau per pengiriman.',null,'receipt')}),{flush:true}),
   final(p).length===1?card('Pembayaran',payDetail(final(p)[0]),{flush:true}):''))
 };
 openWith('inv-actions',(b,{id})=>{
  const {p,t}=getById(id);if(!p)return;const edit=!ro(p),draft=t.status==='draft',active=t.status==='final',pay=edit&&active;
  pop(b,menu([[invoiceLink(p,t),'Rincian tagihan','receipt'],active&&['inv-view','Buka dokumen','file',id],draft&&[J.url(p,'dok/'+t.layout),'Buka draf','file'],draft&&edit&&['inv-new','Ubah tagihan','edit',id],
   pay&&!(t.billedAt&&pays(t).length)&&['inv-billed',t.billedAt?'Batalkan tanda ditagihkan':'Tandai sudah ditagihkan','check',id],pay&&balance(t)>0&&['payment','Catat pembayaran','wallet',id],pay&&p.tax!=='Tanpa PPN'&&['inv-tax','Nomor faktur pajak','hash',id],pay&&isOwner&&balance(t)>0&&t.billedAt&&['writeoff','Hapuskan sisa piutang','undo',id],
   draft&&edit&&['inv-remove','Hapus draf','trash',id,'','',true],pay&&['inv-void','Batalkan tagihan','x',id,'','',true]]),{align:'end'})
 });
 on('inv-view',(b,{id})=>{const {p,t}=getById(id);if(!t)return;const v=p.versions[t.layout]?.findLast(x=>x.sourceId===id&&!x.void);if(v)return LJ.viewer(v,J.titles[t.layout]);go(J.url(p,'dok/'+t.layout))});
 on('inv-void',(b,{id})=>{const {p,t}=getById(id);if(t)LJ.cancelInvoice(p,t)});

 const openingsAt=(scope=J.company)=>load('workspace:'+scope+':opening',[]);
 const openings=()=>openingsAt();LJ.openingsAt=openingsAt;
 const payOf=id=>{
  for(const p of J.projects())for(const t of records(p)){const x=t.payments.find(x=>x.id===id);if(x)return {p,t,x}}
  for(const t of openings()){const x=t.payments.find(x=>x.id===id);if(x)return {t,x}}
  return {}
 };
 const dedTypes=['PPh lainnya','PPh 22','PPh 23','PPh final','PPN dipungut','Fee SIPLAH/marketplace','Biaya bank/admin','Pembulatan','Lainnya'];
 const collect=(p,t)=>{
  if(!t||t.status!=='final'||ro(p)||balance(t)<=0)return;
  const def=banks(),opening=!p;
  const d=form(opening?'Pelunasan piutang awal':'Catat pembayaran',h`<div class="full">${facts([['Referensi',t.id],['Sisa piutang',amount(balance(t))]])}</div>${today('date','Tanggal diterima')}${option('method','Metode',str(['Tunai','Transfer','Cek/Giro','Virtual account','Lainnya']))}${numeric('cash','Uang masuk (Rp)',balance(t))}${field('ref','Referensi','',{optional:true})}${field('bank','Rekening penerima',t.bank||bank(J.org())?.id,{options:[['','Pilih rekening'],...def],full:true})}<div class="full">${details('Potongan',opening?h`${option('kind','Jenis',str([...dedTypes,...isOwner?['Penghapusan piutang']:[]]))}${numeric('disc','Potongan (Rp)',0)}`:h`<div class="fg fg-a">${dedTypes.map((k,i)=>numeric('disc'+i,k+' (Rp)',0))}</div>`)}</div>${field('note','Catatan','',{full:true,optional:true})}<div class="full" id="pay-result"></div><div class="full" hidden id="accept-over">${choice('over','Saya memahami kelebihan pembayaran')}</div>`,(v,d)=>{
   const rows=deduct(v),total=+v.cash+sum(rows,x=>x.value),write=rows.some(t=>t.kind==='Penghapusan piutang');
   if(total<=0)return warn('Isi uang masuk atau potongan.',d);
   if(total>balance(t)&&!v.over)return warn('Konfirmasikan kelebihan pembayaran.',d);
   if(opening&&v.date<t.date)return warn('Tanggal mendahului saldo awal.',d);
   if(write&&(!isOwner||v.note.trim().length<10))return warn('Penghapusan memerlukan alasan sekurang-kurangnya 10 karakter.',d);
   if(v.method==='Transfer'&&!v.bank)return warn('Pilih rekening untuk transfer.',d);
 return Bridge.collect(p,t,v,rows,p?invoiceLink(p,t):undefined)
  },{label:'Catat pembayaran',width:620});
  const f=$('form',d);
  function deduct(v){return (opening?[{kind:v.kind,value:+v.disc}]:dedTypes.map((kind,i)=>({kind,value:+v['disc'+i]}))).filter(x=>x.value>0)}
  function update(){
   const v=Object.fromEntries(new FormData(f)),sumD=sum(deduct(v),x=>x.value),after=balance(t)-(+v.cash||0)-sumD;
   $('button[type=submit]',f).disabled=(+v.cash||0)+sumD<=0||after<0&&!v.over;
   f.elements.bank.closest('.fld').hidden=v.method!=='Transfer';$('#accept-over',d).hidden=after>=0;$('#pay-result',d).innerHTML=String(facts([['Uang masuk',amount(+v.cash||0)],['Total potongan',amount(sumD)],['Pelunasan',amount((+v.cash||0)+sumD)],[after<0?'Kelebihan':'Sisa setelah pembayaran',amount(Math.abs(after))]]))
  }
  f.addEventListener('input',update);update()
 };
 on('payment',(b,{id})=>{const {p,t}=getById(id);if(t)collect(p,t)});
 on('writeoff',(b,{id})=>{const {p,t}=getById(id);if(!isOwner||!t?.billedAt||ro(p)||balance(t)<=0)return;
  AppData.privateAction(()=>form('Hapuskan sisa piutang',h`<div class="full">${facts([['Tagihan',id],['Sisa',amount(balance(t))]])}</div>${today()}${LJ.reason()}`,(v,d)=>{
    if(v.reason.trim().length<10)return warn('Tulis alasan sedikitnya 10 karakter.',d);
 return Bridge.submit('POST','/invoices/'+t.serverId+'/write-off',{client_uuid:unique(),expected:balance(t),received_date:v.date,reason:v.reason})
  },{label:'Hapuskan',danger:true}))
 });
 openWith('pay-actions',(b,{id})=>{
  const {p,x}=payOf(id);if(!x)return;pop(b,menu([['pay-detail','Rincian pembayaran','eye',id],p&&!x.void&&x.cash>0&&['pay-slip','Kuitansi pembayaran','receipt',id],!x.void&&(!x.write||isOwner)&&!ro(p)&&['pay-cancel','Batalkan pembayaran','undo',id,'','',true]]),{align:'end'})
 });
 on('pay-detail',(b,{id})=>{const {x}=payOf(id);if(x)modal('Rincian pembayaran',facts([['Nomor',id],['Tanggal',dateID(x.date)],['Metode',x.method],['Uang masuk',amount(x.cash)],...x.deductions.map(v=>[v.kind,amount(v.value)]),['Total',amount(x.total)],['Referensi',x.ref||'–'],['Catatan',x.note||'–'],['Dibatalkan',x.void||'–']]),closeBtn('Tutup'))});
 on('pay-cancel',(b,{id})=>{
  const {p,t,x}=payOf(id);if(!x||x.void||x.write&&!isOwner||ro(p))return;
  explain('Batalkan pembayaran?',facts([['Nomor',x.id],['Nilai',amount(x.total)]]),(why,d)=>{
 return Bridge.submit('POST',(p?'/payments/':'/opening-receivable-collections/')+(x.serverId||x.id)+'/void',{reason:why})
  })
 });
 on('pay-slip',(b,{id})=>{
  const {p,t,x}=payOf(id);if(!p||x.void||x.cash<=0)return;
  const v=p.versions.KWP?.findLast(v=>v.sourceId===id&&!v.void);
  if(v)return LJ.viewer(v,'Kuitansi pembayaran');
  if(ro(p))return tell('Proyek sudah ditutup.','warn');
  if(p.drafts.KWP?.sourceId===id)return location.assign('/documents/'+p.drafts.KWP.serverId);
 return Bridge.submit('POST','/payments/'+x.id+'/receipt',{client_uuid:unique()},'@redirect')
 });
 on('opening-new',()=>{
  if(ro())return;
  const a=LJ.get('klien').filter(t=>t.active),pr=J.projects().filter(t=>!t.closed);
  if(!a.length)return go('klien');
  const d=form('Catat piutang awal',h`${option('client','Klien',list(a,x=>x.name),null,{full:true})}${field('project','Proyek','',{options:[['','Tanpa proyek'],...list(pr,x=>x.name)],optional:true,full:true})}${field('legacy','Referensi lama','',{required:true,limit:100})}${numeric('amount','Saldo awal (Rp)',0,1)}${today('date','Tanggal efektif')}${field('due','Jatuh tempo','',{type:'date',optional:true})}${field('note','Catatan','',{area:true,full:true,optional:true})}`,(v,d)=>{
   const buyer=a.find(x=>x.id===v.client)?.name,p=J.findProject(v.project);
   if(!buyer||p&&p.buyer!==buyer)return warn('Pilih proyek milik klien ini.',d);
   const rows=openings();if(rows.some(t=>t.buyer===buyer&&norm(t.legacy)===norm(v.legacy)&&t.status!=='void'))return warn('Referensi telah dipakai untuk klien ini.',d);
 return Bridge.submit('POST','/opening-receivables',{client_uuid:unique(),company_id:+J.company,client_id:+v.client,project_id:p?.serverId,amount:+v.amount,effective_date:v.date,due_date:v.due,legacy_reference:v.legacy,notes:v.note},'#tagihan/awal')
  });
  const f=$('form',d),filter=()=>{f.elements.project.value='';for(const o of f.elements.project.options)if(o.value)o.hidden=J.findProject(o.value)?.buyer!==a.find(x=>x.id===f.elements.client.value)?.name};
  f.elements.client.onchange=filter;filter()
 });
 on('opening-pay',(b,{id})=>collect(null,openings().find(t=>t.id===id)));
 on('opening-cancel',(b,{id})=>{const t=openings().find(t=>t.id===id);if(!t||t.status==='void'||ro()||pays(t).length)return warn('Batalkan pelunasan aktif terlebih dulu.');
 explain('Batalkan piutang awal?',t.legacy,why=>Bridge.submit('POST','/opening-receivables/'+t.serverId+'/void',{reason:why}))
 });
 const all=()=>J.projects().flatMap(p=>records(p).map(t=>({...t,p,buyer:p.buyer})));
 const age=t=>t.due?Math.floor((Date.parse(datestring())-Date.parse(t.due))/86400000):-1;
 let q='',filter='active',customer='',ageBand='',prev='';
 const lookup=t=>t.p?invoiceLink(t.p,t):'#tagihan/awal/'+encodeURIComponent(t.id);
 function rows(open){
  const a=(open?openings():all()).filter(t=>(!customer||t.buyer===customer)&&norm([t.id,t.buyer,t.p?.name,t.p?.id,t.legacy].join(' ')).includes(norm(q))&&(filter==='all'||filter==='active'&&t.status!=='void'||filter==='open'&&t.status==='final'&&balance(t)>0||filter==='late'&&t.status==='final'&&balance(t)>0&&age(t)>0||filter==='paid'&&t.status==='final'&&balance(t)<=0||filter==='unbilled'&&t.status==='final'&&!t.billedAt||filter==='part'&&t.status==='final'&&paid(t)>0&&balance(t)>0||filter===t.status)&&(!ageBand||t.status==='final'&&balance(t)>0&&age(t)>0&&(ageBand==='a'?age(t)<=30:ageBand==='b'?age(t)>30&&age(t)<=60:age(t)>60)));
  return tbl(a,[col(open?'Piutang awal':'Tagihan',x=>x.id,{head:true,sub:x=>x.buyer+' · '+(open?x.legacy:x.p.name)}),col('Jatuh tempo',x=>dateID(x.due),{p:2}),col('Nilai',x=>amount(x.amount),{p:2,r:true}),col('Sisa',x=>x.status==='final'?amount(balance(x)):'–',{r:true}),col('Status',state,{stat:true}),col('',x=>h`<div class="row">${B('Buka',lookup(x),null,'t',{small:true})}${!open?more('inv-actions',x.id):''}</div>`,{acts:true,w:'120px'})],{href:lookup,caption:open?'Piutang awal':'Tagihan',empty:empty('Tidak ada catatan','Periksa pilihan atau ubah pencarian.')})
 }
 AppData.register('tagihan',(part,id)=>{
  const open=part==='awal',t=open&&id?openings().find(t=>t.id===id):null;
  if(prev!==part){filter='active';q=customer=ageBand='';prev=part}
  if(t)return page(t.id,h`${head(t.id,{crumb:crumb([['Piutang awal','#tagihan/awal'],[t.id]]),acts:t.status==='final'&&!ro()&&balance(t)>0?button('Catat pelunasan','opening-pay',id,'plus','p'):''})}${body(card('Piutang awal',facts([['Klien',t.buyer],['Referensi',t.legacy],['Tanggal efektif',dateID(t.date)],['Jatuh tempo',dateID(t.due)],['Saldo awal',amount(t.amount)],['Sisa',amount(balance(t))],['Status',state(t)],['Catatan',t.reason||t.note||'–']]),{acts:!ro()&&t.status==='final'&&!pays(t).length?button('Batalkan','opening-cancel',id,'undo'):''}),card('Pelunasan',payDetail(t,true),{flush:true}))}`,'tagihan');
  const hdr=head('Tagihan',{tabs:tabs([['proyek','Tagihan proyek',null,'#tagihan'],['awal','Piutang awal',null,'#tagihan/awal']],open?'awal':'proyek'),acts:ro()?'':B(open?'Catat piutang awal':'Buat tagihan',open?'opening-new':'inv-pick','plus','p')});
  return page('Tagihan',h`${hdr}${bodyCard(h`<div id="billing-list">${rows(open)}</div>`,bar(h`${find('Cari nomor, klien, atau proyek','billing-search',q)}${pick('billing-state','Status',[['active','Berlaku'],['all','Semua status'],['open','Belum lunas'],['part','Sebagian'],['late','Jatuh tempo'],['paid','Lunas'],...!open?[['draft','Draf'],['unbilled','Belum ditagihkan']]:[],['void','Batal']],filter)}${B(customer||ageBand?'Filter aktif':'Filter','billing-filter','filter')}`))}`,'tagihan')
 });
 on('billing-filter',()=>form('Filter tagihan',h`${field('customer','Klien',customer,{options:[['','Semua klien'],...str([...new Set([...J.clientNames(),...openings().map(t=>t.buyer)])])],full:true})}${field('age','Lewat jatuh tempo',ageBand,{options:[['','Semua periode'],['a','1–30 hari'],['b','31–60 hari'],['c','Lebih dari 60 hari']],full:true})}`,(v,d)=>{customer=v.customer;ageBand=v.age;end(d)},{label:'Terapkan',width:430}));
 on('inv-pick',()=>{
  const a=J.projects().filter(x=>!ro(x)&&x.order&&outstanding(x)>0);
  if(!a.length)return modal('Buat tagihan',empty('Belum ada proyek yang dapat ditagihkan','Catat pesanan dan harga terlebih dahulu.',B('Daftar proyek','#proyek')),closeBtn('Tutup'));
  form('Pilih proyek',option('project','Proyek',list(a,x=>x.name),null,{full:true}),(v,d)=>{const p=J.findProject(v.project);closeDialog(d,true);go(J.url(p,'tagihan'));create(p)},{label:'Lanjutkan'})
 });
 AppData.steps.push(()=>{
  if(!$('#billing-search'))return;
  const draw=()=>$('#billing-list').innerHTML=String(rows(path[1]==='awal'));
  $('#billing-search').oninput=e=>{q=e.target.value;draw()};$('#billing-state').onchange=e=>{filter=e.target.value;draw()}
 });
 Object.assign(LJ,{records,final,pending,paid,pays,sync,balance,eligible,selected,getInv,bankName,outstanding,getById,invoiceLink,createInvoice:create,assign,openings,payOf,all,age});
})();

(()=>{
 const {J,W,ro,str,list,commit,ref,explain,plus,s,set,bank,receipt,itemsOf,records,paid,pays,selected,invoiceLink,prepare,remaining}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end,minor,round}=Tools;
 const isInvoice=k=>['INV','NOTA'].includes(k),billKeys=['KW','SPP','KWP','LKW','INV','NOTA'];
 const issued=(p,k)=>p.versions[k]?.findLast(v=>!v.void);
 const livePay=p=>LJ.final(p).flatMap(t=>pays(t)).filter(x=>x.cash>0);
 function docData(p,k,e){
  const po=k==='PO'&&J.buy?LJ.purchaseOf?.(p):null;
  const linked=k==='KWP'?LJ.final(p).find(t=>pays(t).some(x=>x.id===e.sourceId)):billKeys.includes(k)?records(p).find(t=>t.id===e.sourceId&&t.status!=='void'):null;
  const inv=linked||(isInvoice(k)&&!e.revision?LJ.pending(p)||selected(p):selected(p));
  const source=k==='SJ'?LJ.placed(p).find(t=>t.id===e.sourceId)||p.sjDraft||LJ.placed(p).findLast(t=>!t.service):null;
  const pay=k==='KWP'?livePay(p).find(x=>x.id===(e.sourceId||p.activePay))||(!e.sourceId?livePay(p).at(-1):null):null;
  const ship=receipt(p).filter(t=>!inv?.links?.length||inv.links.includes(t.id));
  const mapRow=x=>({...x,n:x.q/1000});
  let entries=p.items,target=p.buyer;
  if(k==='PO'){
   target=po?.supplier||p.vendor||'CV Bintang Komputer';
   entries=po?.lines?.map(mapRow)||[ {name:'Pesanan '+(p.purchase||''),unit:'paket',price:p.buyValue||0,n:1} ];
  }else if(k==='SJ'&&source)entries=source.lines.map(mapRow);
  else if(['BAST','BAPB'].includes(k))entries=receipt(p).flatMap(itemsOf);
  else if(billKeys.includes(k)&&inv?.links?.length)entries=ship.flatMap(itemsOf);
  else if(billKeys.includes(k)&&inv?.kind.startsWith('Termin'))entries=[{name:inv.down?'Uang muka':inv.kind+(inv.percent?' '+fmt(inv.percent)+'%':''),n:1,unit:'termin',price:inv.amount}];
  const figures=J.figures(p,entries,e.date);
  const totalPrice=k==='KWP'?(pay?.cash||0):k==='PO'?sum(entries,t=>LJ.num(t.n,t.price)):billKeys.includes(k)&&inv?inv.amount:figures.value;
  return {entries,totalPrice,target,source,po,inv,pay,figures}
 }
 function annotations(p,k,e,add,data){
  const {figures,inv,source,pay}=data,f=p.facts||{},c=J.companies[p.scope];
  if(['BAST','BAPB','SJ'].includes(k)&&f.location&&!e.address)add('Lokasi   '+f.location);
  if(k==='SJ'&&source){add('Penerima   '+source.recipient);for(const x of source.lines)if(x.serial)add('Nomor seri '+x.name+'   '+x.serial)}
  if(k==='LKW'&&e.localNo)add('Lampiran Kuitansi Nomor '+e.localNo);
  if(k==='PNW'&&f.ref)add('Permintaan   '+f.ref+'   '+dateID(f.request));
  if(k==='PNW'&&f.period)add('Waktu penyerahan   '+f.period);
  if(['BAST','BAPB','SPP'].includes(k)&&f.source)add('Sumber dana   '+f.source+'   '+(f.year||''));
  if(k==='BAPB'&&f.members)add('Tim pemeriksa   '+f.members);
  if(['KW','KWP','SPP'].includes(k)&&f.account)add('Rekening anggaran   '+f.account);
  if(['KW','KWP'].includes(k)&&f.treasurer)add('Bendahara   '+f.treasurer+'   '+(f.treasurerNip||''));
  if(['BAST','KW','SPP'].includes(k)&&f.ppk)add('PPK   '+f.ppk+'   '+(f.ppkNip||''));
  if(k==='PNW'||isInvoice(k)){
   if(figures.tax&&!inv?.kind?.startsWith('Termin'))add('DPP   '+rp(figures.dpp)+'      PPN   '+rp(figures.tax));
   if(isInvoice(k)&&inv?.disc)add('Dikurangi uang muka   '+rp(inv.disc));
   if(c.terms)add('Ketentuan   '+c.terms)
  }
  if(billKeys.includes(k)){
   if(p.channel==='SIPLAH'&&f.sip)add('Pesanan SIPLAH   '+f.sip+(f.va?'   ·   VA '+f.va:''));
   if(k==='KWP'&&pay)add('Diterima   '+dateID(pay.date)+'   ·   '+pay.method+(pay.ref?'   ·   '+pay.ref:''));
   if(inv?.tax)add('Faktur Pajak   '+inv.tax);
   const text=inv?.bankText||c.banks?.filter(x=>x.active&&x.id===inv?.bank).map(LJ.bankName)[0];if(text&&['INV','NOTA','SPP'].includes(k))add('Rekening   '+text)
  }
 }
 function gate(p,x){
  const key=x.key;
  if(key==='SJ'&&!p.sjDraft&&!x.draft&&!x.final||key==='RCV'&&p.items.length&&p.items.every(t=>t.service))return AppData.deliveryPage(p);
  if(isInvoice(key)&&!LJ.pending(p)&&!x.draft&&!x.final)return AppData.billingPage(p);
  if(key==='KWP'&&!x.draft&&!x.final)return AppData.billingPage(p);
 }
 const sourceId=(p,k)=>k==='SJ'?p.sjDraft?.id||LJ.placed(p).findLast(t=>!t.service)?.id:k==='PO'?p.purchase:k==='KWP'?p.activePay||livePay(p).at(-1)?.id:isInvoice(k)?LJ.pending(p)?.id||selected(p)?.id:billKeys.includes(k)?selected(p)?.id:p.id;

const valid=(p,k,v)=>!v?.serverId||ro(p)?'Periksa draf dan status proyek.':!v.sign?'Pilih penanda tangan.':k==='BAST'&&!p.facts?.receiver?'Lengkapi penerima.':k==='BAPB'&&(!p.facts?.team||!v.result||v.result==='with_notes'&&!v.resultNote)?'Lengkapi tim dan hasil pemeriksaan.':['BAST','BAPB'].includes(k)&&!v.scope?.length?'Pilih pengiriman.':'';
 // Q-18. One issuance, one allocation. Every edition has its own immutable pages and signed file.
 const hasAttachment=p=>!!J.plan(p).items.find(t=>t.key==='LKW'&&!t.skipped);
function requestFinal(){
 const p=J.current,k=J.code;if(!p||!J.editor||J.final||ro(p))return;
 const gap=J.missing(J.editor)[0];if(gap)return J.reveal(gap.key);
 confirmAction('Terbitkan dokumen?',body(facts([['Dokumen',J.titles[k]],[k==='PO'?'Pembelian':'Proyek',p.name],['Penanda tangan',J.editor.sign]]),h`<p>Nomor ditetapkan saat dokumen diterbitkan. Versi ini akan disimpan permanen.</p>`),'Terbitkan',()=>Bridge.saveDraft(p,k,J.editor,true))
}
 on('final',requestFinal);
 on('revise',(b,{id})=>{if(!user.correct)return;
  const p=J.current,key=id||J.code,k=key==='LKW'?'KW':key;
  if(!p||ro(p)||!J.done(p,k))return;
  if(p.drafts[k])return go(J.url(p,'dok/'+k));
  const v=issued(p,k);
  if(k==='SJ'&&LJ.placed(p).find(t=>t.id===v?.sourceId)?.status!=='sent')return tell('Surat Jalan hanya bisa direvisi saat barang dikirim.','warn');
  if(!v)return;
  explain('Buat revisi',facts([['Dokumen',J.titles[k]],['Nomor',v.number||'–']]),(why,d)=>{
return Bridge.submit('POST','/documents/'+v.serverId+'/revise',{client_uuid:unique(),reason:why},'@redirect')
  },'Buat revisi',false)
 });
 function cancelInvoice(p,t){
  if(!p||ro(p)||!t||t.status!=='final')return;
  if(pays(t).length)return tell('Batalkan pembayaran aktif lebih dahulu.','warn');
  explain('Batalkan tagihan?',facts([['Tagihan',t.id],['Nilai',amount(t.amount)]]),(why,d)=>{
return Bridge.voidDoc(p,t.layout,why,t.id)
  })
 }
 on('doc-void',(b,{id})=>{if(!user.correct)return;
  const p=J.current,key=id||J.code,k=key==='LKW'?'KW':key;if(!p||ro(p)||!J.done(p,k))return;
  const v=issued(p,k);
  if(isInvoice(k))return cancelInvoice(p,LJ.getInv(p,v?.sourceId)||selected(p));
  if(k==='SJ')return LJ.cancelShip(p,LJ.placed(p).find(t=>t.id===v?.sourceId));
  if(k==='PO'&&!J.buy)return;
  explain('Batalkan dokumen?',J.titles[k]+(k==='KW'&&hasAttachment(p)?' dan Lampiran Kuitansi':'')+' '+(v?.number||'')+'. Nomor tidak dipakai lagi dan dokumen ditandai batal.',(why,d)=>{
return Bridge.voidDoc(p,k,why,v?.sourceId)
  })
 });
 const deleteDraft=interactions['delete-draft'];
 on('delete-draft',(b,d)=>{
  const p=J.current,k=d.id||J.code;if(!p||ro(p))return;
  if(p.drafts[k]?.revision&&(k==='KW'||k==='LKW')&&p.drafts.KW?.revision&&p.drafts.LKW?.revision){
   return confirmAction('Hapus kedua draf revisi?','Kuitansi dan lampirannya tetap memakai versi terbit.','Hapus draf',()=>{
return Bridge.removeDraft(p,'KW')
   },true)
  }
  if(!p.drafts[k]?.revision){if(k==='SJ'&&p.sjDraft)return interactions['ship-drop'](b,d);if(isInvoice(k)&&LJ.pending(p))return interactions['inv-remove'](b,d)}
  return deleteDraft(b,{...d,id:k})
 });
function viewer(v){if(v?.serverId)window.open('/documents/'+v.serverId+'/preview','_blank','noopener')}
 on('snapshot',(b,d)=>{const v=J.current?.versions[d.k]?.[+d.id];if(v&&J.activeDoc(d.k))viewer(v,'Versi '+(+d.id+1)+' · '+J.titles[d.k])});
 Object.assign(LJ,{docData,annotations,hasAttachment,gate,editorGate:gate,viewer,cancelInvoice,sourceId,issued,valid});

 function batchOptions(p,x){
  if(!p||p.scope!==J.company||!J.canScope(p.scope)||!['generate','joint'].includes(x.kind)||x.skipped||x.key==='PO')return [false,false,false];
  const editable=!ro(p)&&!x.locked;
  const create=editable&&!x.draft&&!x.final&&!['SJ','INV','NOTA','KWP','LKW'].includes(x.key);
  return [create,editable&&user.finalize&&!!x.draft&&x.key!=='LKW'&&!valid(p,x.key,x.draft),!!x.draft||!!issued(p,x.key)?.serverId]
 }
 LJ.batchOptions=batchOptions;
 on('batch-doc',(_,d)=>{
  const p=J.current,s=U.v3DocSelection,mode=d.id,index=['draft','final','pack'].indexOf(mode);
  if(!p||index<0||!s?.active||!s.selected.size||p.scope!==J.company)return;
  const chosen=()=>J.plan(p).items.filter(x=>s.selected.has(x.key)&&batchOptions(p,x)[index]);
  const rows=chosen(),n=rows.length;
  if(n!==s.selected.size)return tell('Periksa pilihan dokumen.','warn');
  const title=mode==='draft'?'Buat draf':mode==='final'?'Terbitkan':'Unduh ZIP';
  const message=mode==='draft'?'Draf memakai data proyek dan tidak mengambil nomor.':mode==='final'?'Nomor dokumen diterbitkan setelah semua syarat terpenuhi.':'Berkas PDF disatukan dalam satu arsip ZIP.';
  const modalBody=body(facts(rows.map(x=>[x.name,x.label])),h`<p>${message}</p>`);
  const saved=()=>load('records',[]).find(t=>t.id===p.id&&t.scope===p.scope);
  const seen=JSON.stringify(saved());
  modal(title+' · '+n+' dokumen',modalBody,h`${closeBtn()}${send(mode==='final'?'Terbitkan':title)}`,async(_,dlg)=>{
   if(p!==J.current||p.scope!==J.company||!J.canScope(p.scope)||JSON.stringify(saved())!==seen||chosen().length!==n)return warn('Daftar berubah. Periksa dokumen yang dipilih.',dlg);
return Bridge.batch(p,mode,rows)
  })
 });
 // PALAPA native sheet. Derive eligibility from the actual supplier plan.
 const optionalKeys=['SPP','LKW','TAX','BAPB','KW','KWP'];
 const aliasFor={TAX:'faktur pajak PPN eksternal',TGP:'jawaban tanggapan',LKW:'rincian kuitansi lampiran',BAPB:'berita acara pemeriksaan barang klien',KW:'kwitansi',PNW:'penawaran harga',ORDER:'pesanan klien surat pesanan'};
 function addable(p){
  const have=J.plan(p).items;
  const choices=[...new Set([...Docs.choiceList(p).map(t=>t.key),...optionalKeys])];
  const extra=[...new Set([...p.extra,...choices.filter(k=>['SPP','LKW','TAX'].includes(k))])];
  const candidate={...p,extra,exclude:(p.exclude||[]).filter(k=>!choices.includes(k)),
   enabledDocs:[...new Set([...p.enabledDocs||[],...choices])],disabledDocs:(p.disabledDocs||[]).filter(k=>!choices.includes(k))};
  const list=J.plan(candidate).items.filter(t=>(t.key!=='LKW'||have.some(x=>x.key==='KW'&&!x.skipped))&&choices.includes(t.key)&&!have.some(x=>x.key===t.key)&&!p.drafts[t.key]&&!J.done(p,t.key)&&!p.versions[t.key]?.length);
  list.sort((a,b)=>Object.keys(J.groups).indexOf(a.stage)-Object.keys(J.groups).indexOf(b.stage));
  return {list,have}
 }
 const docTitle=x=>h`${x.name} <span class="doc-code num">${x.key}</span>`;
 const docNote=x=>[J.groups[x.stage],x.key==='LKW'?'Terbit bersama kuitansi':x.kind==='external'?'Terbit di luar aplikasi':x.kind==='receive'?'Dari klien':x.reason||(x.optional?'Opsional':'')].filter(Boolean).join(' · ');
 on('doc-codes',()=>{
  const p=J.current;if(!p)return;
  const {list,have}=addable(p);
  modal('Daftar kode dokumen',facts([...list,...have].map(x=>[x.key,x.name])),closeBtn('Tutup'))
 });
 on('extra-doc',()=>{
  const p=J.current;if(!p||ro(p)||p.scope!==J.company)return;
  const saved=()=>load('records',[]).find(t=>t.id===p.id&&t.scope===p.scope);
  const seen=JSON.stringify(saved()),selected=new Set();
  const {list,have}=addable(p);
  const d=modal('Tambah dokumen',h`<div class="find">${icon('search')}<input class="in" type="search" autofocus aria-label="Cari dokumen" placeholder="Cari kode atau nama dokumen" id="add-doc-q"></div><div id="add-doc-list"></div>`,
   h`${closeBtn()}${send('Tambah')}`,(_,d)=>{
    if(!selected.size||J.current!==p||p.scope!==J.company||ro(p))return;
    if(JSON.stringify(saved())!==seen)return warn('Daftar dokumen berubah. Muat ulang proyek sebelum menambah dokumen.',d);
    const added=addable(p).list.filter(x=>selected.has(x.key));
    if(added.length!==selected.size)return warn('Dokumen sudah ada atau tidak lagi berlaku. Buka ulang daftar.',d);
return Bridge.pack(p,added.map(x=>x.key))
   },{width:560,cls:'sheet palapa-add-docs',titleExtra:IB('help','Daftar kode dokumen','doc-codes',{small:true,cls:'q-dir',tip:'Daftar kode dokumen'}),text:'Dokumen tambahan yang berlaku untuk proyek ini.'});
  const input=$('#add-doc-q',d),target=$('#add-doc-list',d),submit=$('[type=submit]',d);
  function count(){
   submit.disabled=!selected.size;
   ($('span',submit)||submit).textContent=selected.size>1?'Tambah '+selected.size+' dokumen':'Tambah';
   Languages.apply(submit)
  }
  function show(){
   const q=norm(input.value),matches=x=>q.split(/\s+/).every(word=>norm([x.key,x.name,x.short,J.groups[x.stage],aliasFor[x.key]].join(' ')).includes(word));
   const options=list.filter(matches),existing=q?have.filter(matches):[];
   target.innerHTML=String(h`${options.length?h`<ul class="picks">${options.map(x=>h`<li><div class="fld"><label class="ck"><input type="checkbox" name="pick.${x.key}" value="${x.key}"${at({checked:selected.has(x.key)})}><span>${docTitle(x)}<small>${docNote(x)}</small></span></label></div></li>`)}</ul>`:!existing.length?empty(q?'Dokumen tidak ditemukan':'Semua dokumen sudah ada',q?'Coba kode singkat atau kata lain.':'Periksa daftar dokumen proyek.',null,'search'):''}
    ${existing.length?h`<div class="picks-had"><p class="muted small strong">Sudah ada di proyek ini</p><ul class="picks">${existing.map(x=>h`<li class="had"><span class="grow">${docTitle(x)}<small class="muted">${J.groups[x.stage]}</small></span>${st('Sudah ada','netral')}</li>`)}</ul></div>`:''}`);
   Languages.apply(target);count()
  }
  input.oninput=show;target.onchange=e=>{const c=e.target;if(c.matches('input[type=checkbox]')){if(c.checked)selected.add(c.value);else selected.delete(c.value);count()}};
  show()
 });
 openWith('edit-menu',b=>{
  const p=J.current,k=J.code,x=J.activeDoc(k),edit=!ro(p);
  pop(b,menu([!J.final&&edit&&['save-draft','Simpan draf','save'],!J.final&&$('.doc-t')?.offsetWidth&&['pdf','Unduh draf PDF','download'],['doc-print','Cetak','print'],J.final&&Bridge.canShare()&&['doc-share','Bagikan','share'],['doc-history','Riwayat versi','history',k],['panel','Panel kerja','panel-right'],[J.url(p,'data'),'Buka data proyek','external'],
   k==='SJ'&&p.sjDraft&&['ship-edit','Ubah pengiriman','truck'],isInvoice(k)&&LJ.pending(p)&&['inv-new','Ubah tagihan','edit'],
   !J.final&&x?.draft&&edit&&['delete-draft','Hapus draf','trash',k,'','',true],J.final&&edit&&user.correct&&!J.version(p,k)?.archived&&!J.version(p,k)?.void&&['doc-void','Batalkan dokumen','x',k,'','',true]]),{align:'end'})
 });
 function canRemove(p,x){
  return !ro(p)&&!x.final&&!x.draft&&!x.skipped&&!p.versions[x.key]?.length&&x.optional&&!J.done(p,x.key)
   &&(x.key!=='TAX'||p.tax==='Tanpa PPN')&&(optionalKeys.includes(x.key)||Docs.spec(x.key,p.scope)?.custom)
 }
 on('remove-doc',(_,d)=>{
  const p=J.current,x=J.activeDoc(d.id);
  if(!x||!canRemove(p,x))return;
  confirmAction('Keluarkan dokumen dari daftar?',x.name,'Keluarkan',()=>{
   if(J.current!==p||!canRemove(p,x))return;
return Bridge.pack(p,[],x.key)
  })
 });
 function rowActions(p,x){
  const id=x.key,edit=!ro(p),native=x.final&&['generate','joint'].includes(x.kind);
  const versions=p.versions[id]?.length||p.issued[id]||x.draft;
  return [versions&&['doc-history','Riwayat versi','history',id],
   edit&&x.optional&&!x.final&&!x.skipped&&['skip-doc','Lewati dokumen','skip',id],
   native&&edit&&!x.draft&&['revise','Buat revisi','edit',id],
   canRemove(p,x)&&['remove-doc','Keluarkan dari daftar','minus',id],
   edit&&x.draft&&['delete-draft','Hapus draf','trash',id,'','',true],
   edit&&native&&['doc-void','Batalkan dokumen','x',id,'','',true]].filter(Boolean)
 }
 LJ.rowTools=(p,x)=>{
  const list=rowActions(p,x),[one]=list;
  const direct=list.length===1?IB(one[2],one[1]+' · '+x.name,one[0],{data:{id:x.key},small:true,tip:one[1]}):list.length?more('doc-actions',x.key,'Tindakan '+x.name):'';
  return h`<div class="dr-x">${direct}</div>`
 };
 openWith('doc-actions',(b,{id})=>{
  const p=J.current,x=J.activeDoc(id);if(!x)return;
  pop(b,menu(rowActions(p,x)),{align:'end'})
 });
})();

(()=>{
 const {J,W,ro,commit,ref,explain,list,str,s,set}=LJ,{button,details,numeric,option,today,attachment,form,code,body,end,minor,round}=Tools;
 const key='purchases';
 const purchaseAt=scope=>load('workspace:'+scope+':purchases',[]);LJ.purchaseAt=purchaseAt;const buys=()=>J.buy?purchaseAt(J.company):[],find=id=>buys().find(t=>t.id===id),purchaseOf=p=>find(p.purchase);
 const project=t=>J.findProject(t.project);
 const settled=t=>sum(t.payments.filter(x=>!x.void),x=>x.value);
 const subtotal=t=>sum(t.lines,x=>round(x.q,x.price)),value=t=>Number.isSafeInteger(t.amount)?t.amount:subtotal(t);
 const labels={draft:'Draf',ordered:'Dipesan',partial:'Diterima sebagian',received:'Diterima',void:'Batal'};
 const tag=t=>st(labels[t.status],t.status==='received'?'ok':t.status==='partial'?'warn':t.status==='ordered'?'info':'netral');
 const status=t=>settled(t)>=value(t)?'Lunas':settled(t)?'Sebagian':'Belum dibayar';
 const related=p=>buys().filter(t=>t.project===p.id),costTotal=p=>Results.allocation(p)?.cost||0;
 const canEdit=t=>J.buy&&!ro(project(t))&&t.status!=='void';
 const link=t=>'#pembelian/'+t.id;
 const purchaseTable=rows=>tbl(rows,[col('Pembelian',t=>t.id,{head:true,sub:t=>t.supplier}),col('Tanggal',t=>dateID(t.date),{p:2}),col('Status',tag,{stat:true}),col('Pembayaran',status,{p:2}),col('Nilai',t=>amount(value(t)),{r:true}),col('',t=>h`<div class="row">${B('Buka',link(t),null,'t',{small:true})}${more('purchase-menu',t.id,'Kelola '+t.id)}</div>`,{acts:true,w:'113px'})],{href:link,empty:empty('Belum ada pembelian','Periksa filter atau catat pembelian.',null,'package')});
 const costs=p=>tbl(p.costs,[col('Uraian',t=>t.name,{head:true,sub:t=>t.category}),col('Tanggal',t=>dateID(t.date),{p:2}),col('Nilai',t=>amount(t.value),{r:true}),col('',t=>h`<div class="row">${t.proof?button('Bukti','cost-proof',t.id,'eye'):''}${ro(p)?'':IB('trash','Hapus biaya','cost-remove',{small:true,data:{id:t.id}})}</div>`,{acts:true,w:'130px'})],{empty:empty('Belum ada biaya lain')});
 AppData.costPage=p=>!J.buy?denied():J.work(p,'biaya',body(AppData.projectResults(p),card('Pembelian',purchaseTable(related(p)),{acts:ro(p)?'':button('Catat pembelian','purchase','','plus','p'),flush:true}),card('Biaya lain',costs(p),{acts:ro(p)?'':button('Catat biaya','cost','','plus'),flush:true,foot:h`<b>Total biaya tercatat</b><span class="push">${amount(costTotal(p))}</span>`})));
 on('cost',()=>{
  const p=J.current;if(!J.buy||!p||ro(p))return;
  form('Catat biaya lain',h`${today()}${option('category','Kategori',str(['Pengiriman','Transportasi','Jasa','Administrasi','Pajak','Lainnya']))}${field('name','Uraian','',{full:true,required:true})}${numeric('value','Nilai (Rp)',0,1,{full:true})}${attachment('proof','Bukti')}`,async(v,d,f)=>{
 return commit(p,'cost',{...v,file:f.elements.proof.files[0]})
  })
 });
 on('cost-proof',(b,{id})=>{if(J.buy)Tools.showFile(J.current?.costs.find(x=>x.id===id)?.proof)});
 on('cost-remove',(b,{id})=>{const p=J.current;if(J.buy&&!ro(p))confirmAction('Hapus biaya?',p.costs.find(x=>x.id===id)?.name,'Hapus',()=>Bridge.submit('DELETE','/project-costs/'+id),true)});
 let q='',supplier='',state='',job='',check='';
 const rows=()=>purchaseTable(buys().filter(t=>(!supplier||t.supplier===supplier)&&(!state||state===t.status)&&(!job||t.project===job)&&(!check||check===status(t))&&norm([t.id,t.supplier,t.note,project(t)?.name,...t.lines.map(x=>x.name)].join(' ')).includes(norm(q))));
 function detail(t){
  const p=project(t),act=canEdit(t),order=t.status==='draft',receive=['partial','ordered'].includes(t.status);
  const cart=tbl(t.lines,[col('Barang atau jasa',x=>x.name,{head:true,sub:x=>x.stock?'Masuk stok':'Langsung ke proyek'}),col('Jumlah',x=>fmt(x.q/1000)+' '+x.unit,{r:true}),col('Diterima',x=>fmt((x.received||0)/1000),{r:true,p:2}),col('Harga beli',x=>amount(x.price),{r:true}),col('Nilai',x=>amount(round(x.q,x.price)),{r:true})],{caption:'Pembelian'});
  const pay=tbl(t.payments,[col('Tanggal',x=>dateID(x.date),{head:true,sub:x=>x.method}),col('Nilai',x=>amount(x.value),{r:true}),col('Status',x=>x.void?st('Batal','netral'):st('Dibayar','ok'),{stat:true}),col('',x=>!x.void&&act?button('Batalkan','buy-unpay',t.id+':'+x.id,'undo'):'',{acts:true})],{empty:empty('Belum ada pembayaran')});
  const a=head(t.id,{crumb:crumb([[p?p.name:'Pembelian',p?J.url(p,'biaya'):'#pembelian'],[t.id]]),acts:h`${act&&(order||receive)?button(order?'Tandai dipesan':'Terima barang',order?'buy-order':'buy-receive',t.id,order?'check':'package','p'):''}${more('purchase-menu',t.id)}`});
  const status=card('Pembelian',facts([['Supplier',t.supplier],['Tanggal',dateID(t.date)],['Proyek',p?B(p.name,J.url(p,'biaya'),null,'t',{small:true}):'–'],['Status',tag(t)],...(t.po?[['PO',t.po.status==='void'?'Batal':t.po.number||'Draf'],...(t.po.drift?[[ 'Perubahan','Berbeda dengan data pembelian']]:[])]:[]),['Subtotal',amount(subtotal(t))],['Catatan',t.reason||t.note||'–']]),{acts:t.status!=='void'?button(t.po&&t.po.status!=='void'?'Lihat PO':'Buat PO','buy-po',t.id,'file'):''});
  const list=card('Rincian barang',cart,{flush:true,foot:h`<b>Total pembelian</b><span class="push">${amount(value(t))}</span>`});
  const payments=card('Pembayaran supplier',pay,{acts:act?button('Catat pembayaran','buy-pay',t.id,'plus'):'',flush:true,foot:h`<b>Sisa pembayaran</b><span class="push">${amount(value(t)-settled(t))}</span>`});
  const receipts=t.receipts.length?card('Penerimaan',h`<ul class="rws">${t.receipts.map(r=>h`<li><div class="rw"><span class="grow">${r.no} · ${dateID(r.date)} ${r.void?'· Dibatalkan':''}</span>${r.stock?B('Lihat mutasi','#stok/bukti/'+r.no,'history','t',{small:true}):''}</div></li>`)}</ul>`,{flush:true}):'';
  return page(t.id,h`${a}${body(status,list,receipts,payments)}`,'pembelian')
 }
 AppData.register('pembelian',id=>{
  if(!J.buy)return denied();
  if(id)return find(id)?detail(find(id)):denied();
  return page('Pembelian',h`${head('Pembelian',{acts:ro()?'':B('Catat pembelian','purchase','plus','p')})}${bodyCard(h`<div id="purchases">${rows()}</div>`,bar(h`${findControl()}${pick('purchase-state','Status pembelian',[['','Semua status'],...Object.entries(labels)],state)}${B(supplier||job||check?'Filter aktif':'Filter','purchase-filter','filter')}`))}`,'pembelian')
 });
 function findControl(){return h`<label class="find">${icon('search')}<input class="in" id="purchase-q" type="search" aria-label="Cari pembelian" placeholder="Cari supplier atau proyek" value="${q}"></label>`}
 on('purchase-filter',()=>form('Filter pembelian',h`${field('supplier','Supplier',supplier,{options:[['','Semua supplier'],...str([...new Set(buys().map(x=>x.supplier))])],full:true})}${field('job','Proyek',job,{options:[['','Semua proyek'],...list(J.projects(),x=>x.name)],full:true})}${field('check','Pembayaran',check,{options:[['','Semua'],...str(['Belum dibayar','Sebagian','Lunas'])],full:true})}`,(v,d)=>{supplier=v.supplier;job=v.job;check=v.check;end(d)},{label:'Terapkan',width:440}));
 AppData.steps.push(()=>{if(!$('#purchase-q'))return;const draw=()=>$('#purchases').innerHTML=String(rows());$('#purchase-q').oninput=e=>{q=e.target.value;draw()};$('#purchase-state').onchange=e=>{state=e.target.value;draw()}});
 openWith('purchase-menu',(b,{id})=>{
  const t=find(id);if(!t||!J.buy)return;const edit=canEdit(t);
  pop(b,menu([[link(t),'Buka pembelian','eye'],edit&&['purchase','Ubah pembelian','edit',id],edit&&t.status==='draft'&&['buy-order','Tandai dipesan','check',id],edit&&['ordered','partial'].includes(t.status)&&['buy-receive','Terima barang','package',id],edit&&['buy-pay','Bayar supplier','wallet',id],t.status!=='void'&&['buy-po',t.po?'Buka PO':'Buat PO','file',id],edit&&['buy-cancel','Batalkan pembelian','x',id,'','',true]]),{align:'end'})
 });
 on('purchase',(b,{id})=>{
  const t=id&&find(id),p=t?project(t):path[0]==='proyek'?J.current:null;
  if(!J.buy||ro(p)||t&&!canEdit(t))return;
  const a=LJ.get('pemasok').filter(t=>t.active),products=W.items().filter(x=>x.active!==false);
  if(!a.length)return modal('Catat pembelian',empty('Tambahkan supplier dahulu','',B('Data supplier','#pemasok','users')),closeBtn('Tutup'));
  const locked=t&&(!['draft','ordered'].includes(t.status)||t.receipts.length);
  if(locked)return form('Ubah pembelian',field('note','Catatan',t.note,{area:true,full:true}),(v,d)=>Bridge.purchase({...t,note:v.note},true));
  const defaults=p?.items.map((item,i)=>({id:item.itemId||'',name:item.name,unit:item.unit,price:W.product(item.itemId)?.cost||0,q:minor(item.n),stock:false,ref:String(i),received:0}));
  const rows=structuredClone(t?.lines||defaults||[]),jobs=J.projects().filter(x=>!ro(x));
  let dropped=null,undoTimer;
  const selector=[['','Tanpa proyek'],...list(jobs,x=>x.name)];
  const d=form(t?'Ubah pembelian':'Catat pembelian',h`${option('supplier','Supplier',str(a.map(x=>x.name)),t?.supplier)}${today('date','Tanggal',t?.date)}${field('project','Proyek',p?.id||'',{options:selector,full:true,disabled:!!p})}${field('tax','Pajak',t?.raw?.tax_mode||'none',{options:[['none','Tanpa PPN'],['exclusive','Belum termasuk PPN'],['inclusive','Sudah termasuk PPN']],full:true})}<div class="stack-s full" id="buy-lines"></div><div id="buy-estimate" class="full"></div><div class="full">${B('Tambah baris','po-line','plus')}<span id="purchase-undo"></span></div>${field('note','Catatan',t?.note,{area:true,rows:2,full:true,optional:true})}`,(v,d)=>{
   read();if(!rows.length||rows.some(x=>!x.q||!x.name.trim()||!x.unit.trim()||!Number.isSafeInteger(x.price)||x.price<0)||!Number.isSafeInteger(value({lines:rows})))return warn('Periksa nama, jumlah, satuan dan harga beli.',d);
   const next={id:code('PB'),status:'draft',receipts:[],payments:[],...t,date:v.date,project:p?.id||v.project||'',supplier:v.supplier,lines:rows,note:v.note,taxMode:v.tax};
 return Bridge.purchase(next)
  },{width:738,label:'Simpan pembelian'});
  const container=$('#buy-lines',d),els=$('form',d).elements;
  function read(){
   rows.forEach((x,i)=>{const v=k=>els[k+i]?.value||'';if(!els['prod'+i])return;Object.assign(x,{id:v('prod'),name:v('name'),unit:v('unit'),price:+v('price'),q:minor(v('n')),stock:!!els['stock'+i]?.checked,ref:v('ref')})})
  }
  function estimate(){
   read();const lines=rows.map(x=>({n:x.q/1000,price:x.price})),tax=els.tax.options[els.tax.selectedIndex].text;
   if(rows.some(x=>!Number.isSafeInteger(x.q)||!Number.isSafeInteger(x.price))){$('#buy-estimate',d).textContent='Periksa jumlah dan harga beli.';return}
   const sum=LJ.calc({scope:J.company,tax,items:lines},lines,els.date.value);
   $('#buy-estimate',d).innerHTML=String(facts([['Subtotal',amount(sum.base)],['PPN',amount(sum.tax)],['Total pembelian',amount(sum.value)]]))
  }
  $('form',d).addEventListener('input',estimate);
  function draw(){
   const proj=J.findProject(els.project.value);
   container.innerHTML=String(h`${rows.map((x,i)=>{
    const item=W.product(x.id),stock=item&&!item.service&&item.track!==false;
    return h`<section class="grp"><div class="grp-h"><h2>Baris ${i+1}</h2><div class="push">${IB('trash','Hapus baris '+(i+1),'line-del',{small:true,data:{id:i}})}</div></div><div class="fg fg-a">${field('prod'+i,'Barang atau jasa',x.id,{options:[['','Isi langsung'],...list(products,t=>t.sku+' · '+t.name)],full:true})}${field('name'+i,'Nama',x.name,{required:true})}${field('unit'+i,'Satuan',x.unit,{required:true})}${numeric('n'+i,'Jumlah',x.q/1000,.001,{step:.001})}${numeric('price'+i,'Harga beli (Rp)',x.price)}${proj?field('ref'+i,'Baris proyek',x.ref,{options:[['','Tidak ditautkan'],...proj.items.map((t,n)=>[String(n),t.name])] }):''}${stock?choice('stock'+i,'Masuk stok',x.stock):''}</div></section>`
   })}`);
   rows.forEach((x,i)=>{
    els['prod'+i].onchange=()=>{read();const t=W.product(x.id);Object.assign(x,{name:t?.name||'',price:t?.cost||0,stock:!!t&&!t.service&&t.track!==false,unit:t?.unit||'unit'});draw()};
    $('[data-act=line-del][data-id="'+i+'"]',d).onclick=()=>{read();const [removed]=rows.splice(i,1);dropped={removed,i};draw();offerUndo()}
   });estimate()
  }
  function add(){read();rows.push({id:'',name:'',q:1000,unit:'unit',price:0,received:0});draw()}
  const undoArea=$('#purchase-undo',d);
  function hideUndo(){
   clearTimeout(undoTimer);dropped=null;undoArea.replaceChildren()
  }
  function offerUndo(){
   undoArea.innerHTML=String(B('Urungkan','buy-undo',null,'t'));
   const button=$('button',undoArea);
   button.onclick=()=>{
    if(!dropped)return;read();rows.splice(dropped.i,0,dropped.removed);
    hideUndo();draw()
   };
   clearTimeout(undoTimer);undoTimer=setTimeout(hideUndo,6000)
  }
  d.addEventListener('close',hideUndo,{once:true});
  $('[data-act=po-line]',d).onclick=add;els.project.onchange=()=>{read();draw()};if(!rows.length)add();else draw()
 });

 on('buy-order',(b,{id})=>{
  const t=find(id);if(!t||!canEdit(t)||t.status!=='draft')return;
  confirmAction('Tandai dipesan?',facts([['Supplier',t.supplier],['Total',amount(value(t))]]),'Tandai dipesan',()=>Bridge.submit('POST','/purchases/'+t.serverId+'/ordered'))
 });
 on('buy-receive',(b,{id})=>{
  const t=find(id);if(!t||!canEdit(t)||!['ordered','partial'].includes(t.status))return;
  const a=t.lines.map((x,i)=>({...x,i,left:x.q-(x.received||0)})).filter(x=>x.left>0);
  const picker=form('Terima barang',h`${today()}${field('ref','Referensi supplier','',{optional:true})}
   <div class="full"><button class="btn" id="buy-scan-start" type="button">Isi dengan pindai</button><div id="buy-scan-panel" hidden><label class="find">${icon('scan')}<input id="buy-scan" class="in" type="search" placeholder="Pindai kode" aria-label="Pindai kode" autocomplete="off"><span id="buy-factor" class="tag" hidden></span></label><p id="buy-scan-note" class="small" role="status"></p></div></div>${a.map(x=>numeric('q'+x.i,x.name+' · '+x.unit,x.left/1000,0,{max:x.left/1000,step:.001,full:true,note:x.stock?'Masuk stok':'Langsung ke proyek'}))}`,(v,d)=>{
   const items=a.map(x=>({...x,take:minor(v['q'+x.i])})).filter(x=>x.take);
   if(!items.length||items.some(x=>x.take>x.left)||v.date<t.date)return warn('Periksa tanggal dan sisa jumlah barang.',d);
 return Bridge.submit('POST','/stock/receipts',{company_id:+J.company,client_uuid:unique(),record_date:v.date,source:'purchase',purchase_id:t.serverId,purchase_version:t.version,
 supplier_reference:v.ref,lines:items.map(x=>({purchase_line_id:x.serverId,quantity:(x.take/1000).toFixed(3)}))},link(t))
  },{label:'Simpan penerimaan'});
  const scanner=$('#buy-scan',picker),factor=$('#buy-factor',picker),note=$('#buy-scan-note',picker),fields=$('form',picker).elements;
  $('#buy-scan-start',picker).onclick=e=>{
   a.forEach(x=>fields['q'+x.i].value='0');e.target.hidden=true;$('#buy-scan-panel',picker).hidden=false;scanner.focus()
  };
  scanner.oninput=()=>{const m=scanner.value.match(/^([1-9]\d{0,4})[*]/);factor.hidden=!m;factor.textContent=m?'×'+m[1]:''};
  scanner.onkeydown=e=>{
   if(e.key!=='Enter')return;
   e.preventDefault();const m=scanner.value.trim().match(/^(?:([1-9]\d{0,4})[*])?(.+)$/);if(!m)return;
   const candidate=W.findProduct(m[2]),increment=Number(m[1]||1);
   const line=a.find(x=>x.id===candidate?.id&&minor(fields['q'+x.i].value)+increment*1000<=x.left);
   note.textContent=line?line.name:candidate?'Periksa pesanan dan sisa penerimaan.':'Kode '+m[2]+' tidak dikenal.';
   if(line){const input=fields['q'+line.i];input.value=String(+input.value+increment);input.dispatchEvent(new Event('input',{bubbles:true}))}
   scanner.value='';factor.hidden=true
  };
 });
 on('buy-pay',(b,{id})=>{
  const t=find(id);if(!t||!canEdit(t))return;
  form('Pembayaran supplier',h`<div class="full">${facts([['Supplier',t.supplier],['Sisa',amount(value(t)-settled(t))]])}</div>${today()}${option('method','Metode',str(['Transfer','Tunai','Cek/Giro','Virtual account','Lainnya']))}${numeric('value','Jumlah (Rp)',Math.max(0,value(t)-settled(t)),1)}${field('ref','Referensi','',{optional:true})}`,(v,d)=>{
 const record=()=>Bridge.purchasePayment(t,v,+v.value>value(t)-settled(t));
   if(+v.value>value(t)-settled(t))return confirmAction('Pembayaran melebihi sisa?',amount(+v.value),'Tetap catat',record);record()
  },{label:'Catat pembayaran'})
 });
 on('buy-unpay',(b,{id})=>{
  const [k,n]=id.split(':'),t=find(k),x=t?.payments.find(x=>x.id===n);if(!x||x.void||!canEdit(t))return;
 explain('Batalkan pembayaran supplier?',amount(x.value),why=>Bridge.submit('POST','/purchase-payments/'+x.id+'/void',{reason:why}))
 });
 on('buy-cancel',(b,{id})=>{
  const t=find(id);if(!t||!canEdit(t))return;
  if(t.receipts.some(x=>!x.void)||settled(t))return tell('Pembelian telah diterima atau memiliki pembayaran aktif.','warn');
  explain('Batalkan pembelian?',t.id+' · '+t.supplier,(why,d)=>{
 return Bridge.submit('POST','/purchases/'+t.serverId+'/cancel',{reason:why})
  })
 });
 on('buy-po',(b,{id})=>{
  const t=find(id);if(!t||t.status==='void'||!J.buy)return;
 if(t.po&&t.po.status!=='void')return location.assign('/documents/'+t.po.id);
 return Bridge.submit('POST','/purchases/'+id+'/po',{client_uuid:unique()},'@redirect')
 });
 if(J.buy)AppData.lookups.push(()=>buys().map(t=>({label:t.id,sub:t.supplier,href:link(t),group:'Pembelian',icon:'package'})));
 Object.assign(LJ,{buys,purchaseOf,costTotal,related,buyValue:value,settled});
})();

(()=>{
 const {button,form,end,body,details}=Tools;

 AppData.register('galat',key=>{
   const auth=key==='sesi',offline=key==='koneksi';
   const title=auth?'Sesi telah berakhir':offline?'Data belum termuat':'Halaman tidak ditemukan';
   return page(title,bodyCard(empty(title,auth?'Masuk kembali untuk melanjutkan.':offline?'Periksa koneksi lalu muat ulang.':'Periksa tautan atau kembali ke halaman awal.',h`${B('Ke halaman awal','#'+controller.home,'home')}${auth?B('Masuk lagi','#masuk','lock','p'):B('Muat ulang','refresh-local','refresh','p')}`,auth?'lock':'alert')),'')
 });
 on('refresh-local',()=>location.reload());
 AppData.steps.push(()=>{
  if(!$('#main')||AppData.limited())return;
  const key=$('#stock-count-code')||$('#wh-scan')||$('#wh-query')||$('#sales-local')||$('#product-find')||$('#device-scan')||$('#md-find');
  if(!key)return;
  if(load('personal:device',{}).scanner==='Tab'&&key.id!=='device-scan')key.addEventListener('keydown',e=>{if(e.key==='Tab'&&!e.shiftKey&&key.value){e.preventDefault();key.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:false}))}});
  if(['wh-query','product-find'].includes(key.id))key.addEventListener('keydown',e=>{if(e.key!=='Enter')return;const x=Warehouse.findProduct(key.value);if(x){e.preventDefault();go('#'+(key.id==='wh-query'?'stok/':'produk/')+x.id)}});
 });
 document.addEventListener('keydown',e=>{
  if(entryRequired||topDlg()||dropdown||AppData.limited()||e.defaultPrevented||e.ctrlKey||e.altKey||e.metaKey||e.key.length!==1||!/^[\w*]$/.test(e.key)||e.target.closest('input,textarea,select,[contenteditable=true]'))return;
  const key=$('#stock-count-code')||$('#wh-scan')||$('#wh-query')||$('#sales-local')||$('#product-find')||$('#device-scan')||$('#md-find');
  key?.focus({preventScroll:true})
 });
 on('stock-print',(b,{id})=>{
  if(!Warehouse.permissions())return;
  const x=Warehouse.ledger().docs.find(t=>t.no===id);if(!x)return;
  Tools.printView('Cetak bukti stok',h`<div class="summary-print"><h2>${x.kind} · ${x.no}</h2><p>${isK?AppData.company():AppData.project.org().name} · ${dateID(x.date)} · ${x.by}</p><p>${x.memo}</p><table><thead><tr><th>Barang</th><th>Sebelum</th><th>Perubahan</th><th>Sesudah</th></tr></thead><tbody>${x.rows.map(r=>h`<tr><td>${r.name}</td><td>${fmt(r.before/1000)}</td><td>${fmt(r.q/1000)}</td><td>${fmt(r.after/1000)} ${r.unit}</td></tr>`)}</tbody></table></div>`)
 });
})();
AppData.steps.push(()=>{
 const id=registry.open;if(!id)return;registry.open='';
 if(location.hash==='#'+registry.hash)requestAnimationFrame(()=>{const button=document.querySelector('main [data-act="'+id+'"]');if(button&&!button.disabled)button.click()})
});
on('doc-share',()=>Bridge.share());
// A pack configures the required paperwork. Adding to the drawer never removes an earlier choice.
(()=>{
 const {J,ro}=LJ, {button,form}=Tools;
 const preview=p=>{
  const presets=boot.state.packPresets,customer=registry.clients.find(x=>x.id===p.clientId);
  const source=p.pack?'project':customer?.defaultPack?'client':'suggested';
  const preset=p.channel==='SIPLAH'?'siplah':['instansi','sekolah','universitas'].includes(customer?.kind?.toLowerCase())?'spj':'umum';
  const value=p.pack||customer?.defaultPack||presets[preset];
  return {...value,types:value?.types||[],uploads:value?.uploads||[],source,preset:source==='suggested'?preset:value?.preset||''}
 };
 const note=pack=>({project:'Pilihan proyek ini.',client:'Pilihan tersimpan untuk klien ini.',suggested:'Saran berdasarkan jenis klien dan kanal.'})[pack.source];
 const wanted=p=>(p.pack?.uploads||[]).map(k=>[boot.state.uploadKinds[k],p.files.some(x=>x.kindCode===k)||J.org()?.docs?.some(x=>x.kindCode===k)?st('Terunggah','ok'):st('Belum ada','warn')]);
 AppData.packControls=p=>{
  const pack=preview(p);
  return card('Paket dokumen',facts([['Sumber',note(pack)],['Dokumen',pack.types.filter(k=>J.buy||k!=='PO').join(', ')||'–'],...wanted(p)]),
   {acts:h`${Object.keys(p.issued).length?h`<a class="btn" href="/projects/${p.serverId}/documents/zip" download>Unduh ZIP</a>`:''}
   ${!ro(p)?button('Pilih dokumen','edit-pack','','files'):''}`})
 };
 on('edit-pack',()=>{
  const p=J.current;if(!p||ro(p))return;
  const pack=preview(p),presets=boot.state.packPresets,types=boot.state.packTypes.filter(k=>J.buy||k!=='PO');
  const make=(mode,key,label,active)=>h`<label class="ck"><input type="checkbox" name="${mode}" value="${key}"${at({checked:active})}><span>${label}</span></label>`;
  const d=form('Pilih dokumen',h`<div class="full">${note(pack)} ${field('preset','Paket',pack.preset,{options:[['','Pilihan sendiri'],...Object.entries(presets).map(([key,t])=>[key,t.label])]})}</div>
   <fieldset class="grp stack-s"><legend>Dokumen</legend>${types.map(k=>make('types',k,(J.titles[k]||k)+' · '+k,pack.types.includes(k)))}</fieldset>
   <fieldset class="grp stack-s"><legend>Berkas yang dibutuhkan</legend>${Object.entries(boot.state.uploadKinds).map(([k,label])=>make('uploads',k,label,pack.uploads.includes(k)))}</fieldset>
   <div class="full">${make('remember','1','Ingat untuk klien ini',false)}</div>`,
   (v,d,f)=>{const data=new FormData(f);return Bridge.updatePack(p,{types:data.getAll('types'),uploads:data.getAll('uploads'),remember:!!v.remember,preset:v.preset||null},J.url(p))},
   {label:'Simpan pilihan',width:640,cls:'sheet'});
  const select=$('[name=preset]',d),boxes=$$('input[name=types],input[name=uploads]',d);
  select.onchange=()=>{const item=presets[select.value];if(item)for(const box of boxes)box.checked=item[box.name].includes(box.value)&&(box.value!=='faktur_pajak'||J.org().taxes?.at(-1)?.pkp)};
  for(const box of boxes)box.onchange=()=>select.value=''
 });
})();
