'use strict';
(()=>{
const buy=AppData.authorized('purchases'),manage=Boolean(user.grants.length),companies=load('org:companies',{});
const canScope=key=>Object.hasOwn(companies,key)&&user.grants.includes(String(key));
let scope=canScope(load('company'))?load('company'):Object.keys(companies).find(canScope)||'';
const org=()=>companies[scope],byKey=(code,key)=>code+'-'+scope+'-'+key;
const item=(name,n,unit,price,spec='')=>({name,n,unit,price,spec});
const isPkp=key=>!!companies[key]?.taxes?.findLast(t=>t.start<=datestring())?.pkp;
const defaultTax=key=>isPkp(key)?'Belum termasuk PPN':'Tanpa PPN';
const projectTax=p=>p.items.length&&isPkp(p.scope)?p.tax:defaultTax(p.scope);
const make=p=>({issued:{},drafts:{},versions:{},proofs:{},skips:{},events:[],extra:[],tax:defaultTax(p.scope),items:[],costs:[],payments:[],...p});
const all=load('records',[]).map(make);
const persist=()=>false,projects=()=>all.filter(t=>canScope(t.scope)&&t.scope===scope),findProject=id=>projects().find(p=>p.id===id)||(buy?registry.purchaseSheets.find(p=>p.scope===scope&&p.id===id):null);
// Existing two-field snapshots have only text and a date. Do not invent an actor or a time.
for(const p of all){
 const history=p.events||[];
 p.events=history.map((e,index)=>Array.isArray(e)?{
  eventId:'legacy:'+p.scope+':'+p.id+':'+(history.length-index),actorId:null,actorName:e[2]||null,
  companyId:p.scope,projectId:p.id,action:e[0],timestamp:null,when:e[1]
 }:e)
}
const readableEvent=e=>buy||!/(pembelian|biaya|PO\b|supplier|pemasok)/i.test(e.action);
const displayEvent=(e,label='')=>[e.action+(e.reason?' · '+e.reason:''),(label?label+' · ':'')+e.when,e.actorName||'Pelaku tidak tercatat'];
const recentEvents=list=>list.flatMap(p=>{
 const e=p.events.find(readableEvent);
 return e?[displayEvent(e,p.buyer)]:[]
}).slice(0,4);
function record(p,action){return Bridge.projectChange(p,action)}
let current,section,docKey,editor,zoom='page',pageIndex=0,half='isi',draftBox=null,choiceProject=null,scrollData={},docFilter='all',docTerm='',q=location.pathname==='/projects'?new URLSearchParams(location.search).get('q')||'':'',client='',sort='new',listMode='rows';
const openState={},scopeList=()=>Object.keys(companies).filter(canScope).map(x=>[x,companies[x].name]),clients=()=>[...new Set(projects().map(x=>x.buyer))];
function prefs(){const p=load('visits-'+scope,{pins:[],recents:projects().filter(t=>!t.closed).slice(0,2).map(({id})=>({id}))});p.pins=p.pins.filter(findProject);p.recents=p.recents.filter(x=>findProject(x.id));return p}
function visit(p){const f=prefs();f.recents=[{id:p.id},...f.recents.filter(x=>x.id!==p.id)].slice(0,10);save('visits-'+scope,f)}
function switchScope(key,target='proyek'){
 if(!canScope(key)||guard("#"+target,()=>switchScope(key,target)))return;
 return Bridge.submit('PUT','/preferences/company-filter',{company:key},'#'+target)
}
function changeCompany(b){
 const rows=scopeList();if(!b||rows.length<2)return;
 pop(b,h`<div class="menu" role="group" aria-label="Pilih perusahaan">${rows.map(([id,name])=>h`<button type="button" data-act="company-set" data-id="${id}"${at({'aria-current':id===scope?'true':null})}>
 ${icon('building')}<span class="grow"><b>${name}</b><small>${companies[id].code} · ${companies[id].active===false?'Nonaktif':companies[id].office}</small></span>${id===scope?icon('check','i-s'):''}</button>`)}</div>`,
 {cls:'company-choices keep',title:'Pilih perusahaan',width:296})
}
on('company-set',(_,d)=>{
 if(!canScope(d.id))return;
 const drawer=$('dialog.drawer[open]');
 if(d.id===scope){$('[data-pop=company]',drawer||document)?.focus({preventScroll:true});return}
 if(drawer)closeDialog(drawer,true);
 switchScope(d.id)
});
openWith('company',changeCompany);
function companyHeader(){
 return h`<div class="org-switch">${scopeList().length>1?h`<button type="button" data-act="company" data-pop="company" aria-haspopup="dialog" aria-expanded="false" data-tip="${org().name}" data-tip-side="right" aria-label="Pilih perusahaan, ${org().name}">${icon('building')}<span class="clip">${org().name}</span>${icon('chev-down','i-s')}</button>`:h`<div>${icon('building')}<span class="clip">${org().name}</span></div>`}</div><div class="sep" role="separator"></div>`
}
function resumeUrl(p){
 const saved=load('personal:resume:'+p.scope+':'+p.id,'');
 const [area,key]=saved.split('/');
 const ok=area==='dok'?plan(p).items.some(t=>t.key===key&&!t.skipped&&!t.locked):areas.some(t=>t[0]===area);
 return url(p,ok?saved:'')
}
const url=(p,k='')=>'#proyek/'+p.id+(k?'/'+k:''),lineValue=t=>Tools.round(Math.round(t.n*1000),t.price),subtotal=p=>sum(p.items,lineValue),round=(n,d)=>Number((BigInt(n)+BigInt(d)/2n)/BigInt(d));
function figures(p,items=p.items,date){const t=boot.state.totals?.[p.serverId];return t&&p.items===items&&!date?{value:t.total,dpp:t.dpp,tax:t.ppn,base:t.total-t.ppn}:LJ.calc(p,items,date)}
const total=p=>figures(p).value,portion=p=>p.items.slice(0,p.delivered||p.items.length),invoice=p=>figures(p,portion(p)).value;
const titles={PNW:'Surat Penawaran Harga',ORDER:'Pesanan klien',SJ:'Surat Jalan',RCV:'Konfirmasi penerimaan',BAST:'Berita Acara Serah Terima',BAPB:'Berita Acara Pemeriksaan Barang',INV:'Invoice',NOTA:'Nota',KW:'Kuitansi',KWP:'Kuitansi Pembayaran',LKW:'Lampiran Kuitansi',SPP:'Surat Permintaan Pembayaran',TAX:'Faktur Pajak',PO:'Surat Pesanan ke pemasok'};
const shortName={PNW:'Penawaran harga',ORDER:'Pesanan klien',SJ:'Surat Jalan',RCV:'Konfirmasi penerimaan',BAST:'Serah terima',BAPB:'Pemeriksaan barang',INV:'Invoice',KWP:'Kuitansi pembayaran',SPP:'Permintaan pembayaran',PO:'Pesanan pemasok'};
const areas=[['docs','Dokumen'],['data','Data proyek'],['berkas','Berkas masuk'],['kirim','Pengiriman'],['tagihan','Tagihan & pembayaran'],...(buy?[['biaya','Biaya & pembelian']]:[]),['riwayat','Riwayat']];
const groupNames={bid:'Penawaran & pesanan',send:'Pengiriman & serah terima',bill:'Tagihan & pembayaran',cost:'Pembelian'};
const requested=(p,key)=>registry.document?.project_id===p.serverId&&registry.document?.type===key&&path[2]==='dok'&&path[3]===key?registry.document:null;
const version=(p,key)=>p.versions[key]?.find(x=>x.serverId===requested(p,key)?.id)||p.versions[key]?.findLast(x=>!x.void&&!x.archived),done=(p,key)=>!!(p.issued[key]||version(p,key)&&!version(p,key).void||p.proofs[key]||(key==='ORDER'&&p.order)||(key==='RCV'&&p.delivery==='received'));
function plan(p){
 const service=p.items.length&&p.items.every(x=>x.service);const defs=[['PNW','bid','generate',!p.items.length?'Tambahkan barang atau jasa':'',!!p.order&&!p.issued.PNW&&!p.drafts.PNW],['ORDER','bid','receive',''],
 ['SJ','send','generate',!p.order?'Menunggu pesanan klien':!p.items.length?'Lengkapi barang':''],
 ['RCV','send','confirm',service?!p.order?'Menunggu pesanan klien':'':!done(p,'SJ')?'Menunggu surat jalan':''],
 ['BAST','send','joint',p.delivery!=='received'?'Konfirmasikan penerimaan barang':''],
 ['BAPB','send','joint',p.delivery!=='received'?'Konfirmasikan penerimaan barang':'',true],
 [p.layout||'INV','bill','generate',!p.items.length?'Lengkapi rincian barang':!p.order?'Menunggu pesanan klien':''],
 ['KW','bill','generate',!p.billed?'Menunggu tagihan':'',true],
 ['KWP','bill','generate',!p.paid?'Menunggu pembayaran terkonfirmasi':'',true],
 ...(p.tax!=='Tanpa PPN'||p.extra.includes('TAX')?[['TAX','bill','external','',true]]:[]),
 ...p.extra.filter(x=>['SPP','LKW'].includes(x)).map(x=>[x,'bill','generate',!p.billed?'Menunggu tagihan':'',true]),
 ...(buy&&p.purchase?[['PO','cost','generate','',true]]:[])];
 const items=Docs.plan(p,defs).filter(([key])=>(!p.standalone||key==='PO')&&!(key==='SJ'&&service)&&!p.exclude?.includes(key)).map(([key,stage,kind,reason,optional])=>{
  const rev=version(p,key),draft=p.drafts[key],finished=done(p,key)&&(!draft||!!draft.revision||LJ.ro(p)),no=rev?.number||p.issued[key]||'',skipped=p.skips[key],locked=!finished&&!skipped&&!!reason;
  const href=url(p,'dok/'+key),waiting=kind==='confirm',incoming=['receive','external'].includes(kind);
  const label=skipped?'Dilewati':draft&&!locked&&!LJ.ro(p)?'Draf':finished?(waiting?'Diterima':incoming?'Tersimpan':rev?'Final':'Final'):draft?'Draf':locked?'Menunggu':incoming?'Belum diterima':waiting?'Perlu konfirmasi':'Belum dibuat';
  let act=LJ.ro(p)?'Lihat':draft&&!locked?'Lanjutkan':finished?'Buka':skipped?'Pulihkan':locked?'Lihat syarat':draft?'Lanjutkan':incoming?'Catat':waiting?'Konfirmasi':'Buat draf';
  const why=skipped||(!draft&&no)||(rev?'Versi '+p.versions[key].length+'':finished?(p.proofs[key]?.name||(waiting?p.receiver:p.order)):draft?'Draf · '+(draft.date?dateID(draft.date):'Belum bertanggal'):reason||({receive:'Diterima dari klien',external:'Terbit di luar aplikasi',confirm:'Penerima dan tanggal',joint:'Bersama klien'}[kind])||(key==='LKW'?'Terbit bersama kuitansi':optional?'Opsional':''));
  const tone=finished?'ok':draft?'draf':skipped?'warn':locked?'netral':waiting?'info':'netral',state=finished?'ok':skipped?'skip':locked?'lock':draft?'work':waiting?'wait':'todo';
  const change=Docs.flag(p,key);
  if(change&&draft&&!locked&&!LJ.ro(p))act='Tinjau perubahan';
  return {key,id:key,code:incoming||waiting?'':key,stage,kind,reason,optional,done:!!(finished||skipped),final:finished,draft,locked,skipped,name:titles[key],title:titles[key],short:shortName[key]||titles[key],label:change||label,why:why||'',act,tone:change?'warn':tone,state,href}
 });
 const required=items.filter(x=>!x.optional),count={total:required.length,done:required.filter(x=>x.done).length};
 let first=items.find(x=>x.draft&&!x.locked&&x.label==='Data berubah')||required.find(x=>!x.done&&!x.locked)||items.find(x=>!x.done&&!x.locked&&x.draft);
 const stages=Object.entries(groupNames).map(([key,label])=>{
  const tasks=items.filter(x=>x.stage===key),core=tasks.filter(t=>!t.optional),members=core.length?core:tasks,n=members.filter(t=>t.done).length;
  return {key,label,tasks,total:members.length,done:n,extra:tasks.length-members.length,state:n===members.length?'ok':tasks.some(t=>!t.done&&!t.locked)?'todo':'lock',description:n+' dari '+members.length+' selesai'}
 }).filter(x=>x.tasks.length);
 if(!p.items.length){const step={key:'items',stage:'bid',id:'items',title:'Lengkapi barang dan harga',short:'Barang & harga',state:'todo',why:'Isi barang untuk penawaran',href:url(p,'data/barang')};stages[0].tasks.unshift(step);first=step}
 if(LJ.ro(p))first=null;
 return {items,stages,count,first,message:'Semua dokumen wajib selesai.'}
}
function phase(p){return p.closed||(p.billed?p.paid>=p.billed?'Lunas':'Tagihan':done(p,'BAST')?'Tagihan':p.delivery==='received'?'Serah terima':p.order?'Pengiriman':'Penawaran')}
const next=p=>{if(p.closed)return {label:'Lihat proyek',href:url(p)};const f=plan(p);return p.billed?{href:url(p,'tagihan'),label:'Lihat tagihan'}:f.first?{href:f.first.href,label:f.first.key==='items'?'Tambah barang':f.first.draft?'Lanjutkan '+f.first.key:f.first.key==='RCV'?'Konfirmasi':f.first.kind==='receive'?'Catat pesanan':'Buat '+f.first.key}:{href:url(p),label:'Buka proyek'}};
const activeBills=()=>projects().filter(x=>x.billed&&x.billed>x.paid),hasActiveCompany=()=>scopeList().some(([k])=>companies[k].active!==false),
newButton=()=>manage&&hasActiveCompany()?B('Buat proyek','#baru','plus','p',{data:{action:'A-PRJ-01'}}):h`<button type="button" class="btn p" disabled aria-describedby="why-disabled">Buat proyek</button>`;
function tasks(){
 return projects().filter(p=>!p.closed&&(plan(p).first||p.billed>p.paid)).map(p=>{const f=plan(p),n=next(p);return {title:p.billed?'Tinjau tagihan '+(p.issued[p.layout||'INV']||p.id):f.first?.title||n.label,sub:p.name,icon:p.billed?'receipt':'file',href:n.href,text:p.billed?'Belum lunas':f.first?.label||'Perlu dilengkapi',tone:p.billed?'warn':'',at:dateID(p.date)}})
}
function navigation(){return [nav('beranda','Beranda','home'),nav('tugas','Tugas saya','list-checks'),nav('proyek','Daftar proyek','folder'),nav('dokumen','Arsip dokumen','files'),nav('nomor','Register nomor','hash'),...isOwner?[nav('templat','Templat dokumen','layers')]:[],nav('tagihan','Tagihan','receipt'),...buy?[nav('pembelian','Pembelian','package',true)]:[],nav('stok','Stok','boxes',!buy),nav('klien','Data master','users'),...AppData.authorized('reports')||AppData.authorized('profit')?[nav('laporan','Laporan','chart')]:[],nav('pengaturan','Pengaturan','settings',true)]}
function dashboard(){
 const list=projects().filter(p=>!p.closed),a=activeBills(),work=tasks(),waiting=list.filter(p=>p.delivery==='sent');
 const tiles=[['Proyek berjalan',list.length,'Daftar proyek','#proyek'],['Pengiriman',waiting.length,'Menunggu penerima','#proyek/kirim'],['Tagihan terbuka',a.length,'Belum lunas','#tagihan'],isOwner?['Sisa piutang',amount(sum(a,t=>t.billed-t.paid)),org().name,'#laporan']:['Tugas saya',work.length,'Perlu ditinjau','#tugas']].map(([label,value,note,href])=>U.stat({label,value,note,href}));
 const pending=card('Perlu dikerjakan',work.length?U.workRows(work):empty('Tidak ada tugas'),{note:work.length+' tugas',flush:true,foot:B('Tugas saya','#tugas',null,'t',{small:true})});
 const stats=card('Kesiapan dokumen',h`<ul class="rws">${list.slice(0,5).map(p=>{const {count:c}=plan(p);return h`<li><a href="${url(p)}" class="rw">${U.meter(c.done,c.total)}<span class="grow"><b class="clip">${p.name}</b><small>${c.done} dari ${c.total} selesai</small></span></a></li>`})}</ul>`,{flush:true});
 const run=card('Proyek berjalan',h`<ul class="rws">${list.slice(0,5).map(p=>h`<li><a class="rw" href="${url(p)}"><span class="grow"><b class="clip">${p.name}</b><small class="clip">${p.id} · ${p.buyer}</small></span>${st(phase(p),'netral')}</a></li>`)}</ul>`,{flush:true,acts:h`${B('Semua proyek','#proyek',null,'t',{small:true})}${B('Buat proyek','#baru','plus','',{small:true})}`});
 const events=card('Aktivitas terakhir',infoTrail(recentEvents(list)),{flush:true});
 return page('Beranda',U.adminHome(tiles,pending,stats,run,events),'beranda')
}

const scopes={semua:p=>true,tawar:p=>phase(p)==='Penawaran',kirim:p=>phase(p)==='Pengiriman',serah:p=>phase(p)==='Serah terima',tagih:p=>phase(p)==='Tagihan',arsip:p=>!!p.closed||phase(p)==='Lunas'};
function matches(chosen=client,order=sort,period='projects'){const s=scopes[path[1]]||scopes.semua;return projects().filter(p=>s(p)&&Ranges.within(period,p.date)&&(!chosen||p.buyer===chosen)&&norm(p.name+' '+p.id+' '+p.buyer).includes(norm(q))).sort((a,b)=>order==='title'?a.name.localeCompare(b.name):order==='amount'?total(b)-total(a):b.date.localeCompare(a.date))}
function rows(){
 const ps=matches();if(!ps.length)return empty('Proyek tidak ditemukan','Ubah pencarian atau filter.',B('Hapus pencarian dan filter','reset-projects'),'search');
 const link=p=>B(next(p).label,next(p).href,null,'t',{small:true});
 const acts=p=>h`<div class="row">${link(p)}${more('project-row',p.id,'Tindakan '+p.name)}</div>`;
 const pin=p=>IB('pin',prefs().pins.includes(p.id)?'Lepas sematan':'Sematkan','pin',{pressed:prefs().pins.includes(p.id),small:true,data:{id:p.id}});
 if(listMode==='cards')return h`<ul class="rws short-projects">${ps.map(p=>h`<li class="rw" data-href="${resumeUrl(p)}">
  <a class="grow" href="${resumeUrl(p)}"><b>${U.text(p.name,'item')}</b><small>${p.id} · ${p.buyer}</small></a>
  ${st(phase(p),p.billed?'warn':p.delivery?'info':'netral')}${amount(total(p))}${acts(p)}</li>`)}</ul>`;
 return tbl(ps,[col('Proyek',p=>p.name,{head:true,sub:p=>p.id+' · '+p.buyer}),col('',pin,{w:'40px',p:2,cls:'pin-cell'}),col('Dokumen',p=>{const n=plan(p).count;return h`<span class="num">${n.done}/${n.total}</span>`},{w:'10%',p:2}),col('Tahap',p=>st(phase(p),p.billed?'warn':p.delivery?'info':'netral'),{w:'122px',stat:true}),col('Nilai proyek',p=>amount(total(p)),{r:true,w:'156px'}),col('Diperbarui',p=>h`<span class="num">${dateID(p.date)}</span>`,{w:'128px',p:2}),col('',acts,{acts:true,w:'180px'})],{href:p=>resumeUrl(p),caption:'Daftar proyek',cls:'native-projects'})
}
function projectList(){
 const filters=[['semua','Semua'],['tawar','Penawaran'],['kirim','Pengiriman'],['serah','Serah terima'],['tagih','Tagihan'],['arsip','Arsip']].map(([k,l])=>[k,l,projects().filter(scopes[k]).length,'#proyek/'+k]);
 const h1=head('Daftar proyek',{tabs:tabs(filters,path[1]||'semua','Tahap proyek'),acts:newButton()});
 const range=Ranges.get('projects'),applied=[client,sort!=='new',range.key!=='semua'].filter(Boolean).length;
 const filter=B(applied?'Filter ('+applied+')':'Filter','filter-p','filter','',{cls:'flt-b'});
 const list=segment([['rows','Tabel','table'],['cards','Daftar ringkas','list-checks']],listMode,'list-mode');
 const tools=h`<div class="bar project-bar"><label class="find">${icon('search')}<input type="search" class="in" aria-label="Cari nama, nomor, atau klien" id="project-search" placeholder="Cari" value="${q}" autocomplete="off"></label>${filter}<div class="push row">${list}</div></div>
  ${applied?h`<div class="row-w project-tags">${[[client,'client'],[sort==='title'?'Nama proyek':sort==='amount'?'Nilai terbesar':'','sort'],[range.key==='semua'?'':range.label,'period']].filter(([s])=>s).map(([s,id])=>B(s,'drop-project-filter','x','t',{small:true,aria:'Hapus '+s,data:{id}}))}</div>`:''}`;
 return page('Daftar proyek',h`${h1}${!hasActiveCompany()?h`<p class="muted" id="why-disabled">Minta Owner mengaktifkan perusahaan Anda sebelum membuat proyek.</p>`:''}${bodyCard(h`<div id="records">${rows()}</div>`,tools)}`,'proyek')
}
on('list-mode',(b,d)=>{listMode=d.id;repaint();$('[data-act=list-mode][aria-pressed=true]')?.focus({preventScroll:true})});
on('reset-projects',()=>{q=client='';sort='new';Ranges.set('projects','semua');go('#proyek')});
on('drop-project-filter',(_,{id})=>{
 if(id==='client')client='';if(id==='sort')sort='new';if(id==='period')Ranges.set('projects','semua');repaint()
});
on('filter-p',b=>{
 const key='project-filter';
 Ranges.set(key,Ranges.get('projects').key);
 const d=modal('Filter proyek',h`<div class="stack">
  ${field('buyer','Klien',client,{options:[['','Semua klien'],...clients()]})}
  ${field('sort','Urutkan',sort,{options:[['new','Diperbarui'],['title','Nama proyek'],['amount','Nilai terbesar']]})}
  <div><p class="flab">Terakhir diperbarui</p><div id="filter-range"></div></div>
  <p class="muted small" role="status" id="project-preview"></p>
  </div>`,h`${B('Hapus filter','clear-project-filter',null,'t')}${closeBtn()}${send('Terapkan')}`,(data,d)=>{
   client=data.buyer;sort=data.sort;Ranges.set('projects',Ranges.get(key).key);closeDialog(d,true);repaint();
   $('[data-act=filter-p]')?.focus({preventScroll:true})
  },{anchor:b,cls:'flt project-filters',width:438});
 const form=$('form',d);
 const preview=()=>{$('#project-preview',d).textContent=matches(form.elements.buyer.value,form.elements.sort.value,key).length+' proyek ditemukan.'};
 const draw=()=>{
  const host=$('#filter-range',d);
  host.innerHTML=String(Ranges.widget(key,'semua',()=>{draw();$('[data-pop=periode]',host)?.focus({preventScroll:true});return false}));
  Languages.apply(host);preview()
 };
 draw();form.onchange=preview;
 $('[data-act=clear-project-filter]',d).onclick=e=>{
  e.preventDefault();form.elements.buyer.value='';form.elements.sort.value='new';Ranges.set(key,'semua');draw()
 }
});

function projectMenu(b,p,inside){
 if(!p)return;
 const pinned=prefs().pins.includes(p.id);
 const links=menu([!inside&&[resumeUrl(p),'Buka proyek','folder-open'],['pin',pinned?'Lepas sematan':'Sematkan','pin',p.id],manage&&!LJ.ro(p)&&['edit-info','Ubah data proyek','edit',p.id],manage&&['duplicate','Duplikat proyek','copy',p.id],[url(p,'riwayat'),'Riwayat proyek','history'],['cycle','Status proyek','check-circle',p.id],'-',['project-copy','Salin tautan','link',p.id],['switch-project','Beralih proyek','swap','','','Ctrl K']]);pop(b,inside&&mobile()?h`<div class="pop-h"><div class="grow"><b translate="no">${p.name}</b><p class="muted small" translate="no">${p.id} · ${p.buyer}</p></div></div>${links}`:links,{width:268,align:inside?'start':'end'})
}
openWith('proyek',b=>projectMenu(b,current,true));openWith('project-row',(b,d)=>projectMenu(b,findProject(d.id),false));
on('switch-project',()=>palette('projects'));
on('project-copy',async(b,d)=>{const p=findProject(d.id);if(!p)return;const link=new URL('/projects/'+p.serverId+'/documents',location.origin);try{await navigator.clipboard.writeText(link.href);tell('Tautan disalin')}catch{modal('Tautan proyek',field('url','Salin tautan ini',link.href,{readonly:true}),closeBtn('Tutup'));$('#f-url').select()}});
on('pin',(b,d)=>{const f=prefs(),pin=f.pins.includes(d.id);if(!findProject(d.id))return;f.pins=pin?f.pins.filter(x=>x!==d.id):[d.id,...f.pins];save('visits-'+scope,f);repaint();tell(pin?'Sematan dilepas':'Proyek disematkan')});
let lastDeleted=null,expiryTimer,focusNew=false;
let setup=null,stepN=0,bypass=false,correcting=false,goodsDraft=null;
const infoFields=(x,create=false)=>h`<div class="fg fg-a">${field('name','Nama proyek',x.name,{full:true,required:true,limit:200})}${field('company','Perusahaan',x.scope,{options:scopeList().filter(([k])=>!create||companies[k].active!==false),disabled:!create||scopeList().length===1})}${field('buyer','Klien',x.buyer,{required:true,readonly:!!x.billed})}${field('unit','Unit',x.unit,{optional:true,readonly:!!x.billed})}${field('pic','Narahubung',x.pic,{optional:true})}${field('channel','Kanal',x.channel,{options:['Reguler','SIPLAH']})}${field('tax','Pajak',x.tax,{options:['Tanpa PPN','Belum termasuk PPN','Sudah termasuk PPN'],disabled:!create||!isPkp(x.scope),note:create?'Tanpa barang, pajak mengikuti pengaturan perusahaan.':'Ubah pajak di Barang & harga.'})}</div>`;
const itemFields=(x={})=>h`<div class="fg fg-a">${field('name','Nama barang atau jasa',x.name,{required:true,full:true})}${field('spec','Spesifikasi',x.spec,{optional:true,full:true})}${field('n','Jumlah',x.n||1,{type:'number',required:true,min:0.001,step:0.001,max:100000})}${field('unit','Satuan',x.unit||'unit',{required:true})}${field('price','Harga jual satuan (Rp)',x.price,{type:'number',min:0,max:99999999999,full:true,required:true})}</div>`;
function editItem(p,n=-1){
 if(!manage||!p||LJ.ro(p)||p.delivery||p.billed)return;const adding=n<0;
 const x=adding?{}:p.items[n];if(!x)return;
 const dlg=modal(adding?'Tambah barang atau jasa':'Ubah barang',itemFields(x),h`${closeBtn()}${send(adding?'Tambahkan':'Simpan')}`,(data,d)=>{
 const v=item(data.name.trim(),+data.n,data.unit.trim(),+data.price,data.spec.trim());LJ.linkItem(p,v);if(!v.name||!v.unit||!Tools.minor(data.n)||!Number.isSafeInteger(lineValue(v))||subtotal(p)-(adding?0:lineValue(x))+lineValue(v)>99999999999999)return warn('Periksa nama, satuan, dan nilai barang.',d);
 adding?p.items.push(v):p.items[n]=v;
 if(p!==setup)record(p,adding?'menambah barang':'mengubah barang');
 else setup.changed=true;closeDialog(d,true);repaint()
 },{guard:true});LJ.bindItem(dlg,p,x)
}
function goodsTable(p,editing=true,items=p.items,canRemove=true){
 if(!items.length)return empty('Belum ada barang atau jasa','Tambahkan rincian untuk membuat penawaran.',null,'package');
 const sumInfo=figures(p,items);return h`${tbl(items,[col('Barang atau jasa',x=>x.name,{head:true,sub:x=>x.spec}),col('Jumlah',x=>fmt(x.n)+' '+x.unit,{r:true,w:'110px'}),col('Harga satuan',x=>amount(x.price),{r:true,w:'160px'}),col('Jumlah harga',x=>amount(lineValue(x)),{r:true,w:'164px'}),editing&&col('',x=>h`<div class="row">${IB('edit','Ubah '+x.name,'edit-item',{small:true,data:{id:p.items.indexOf(x)}})}${canRemove?IB('trash','Keluarkan '+x.name,'remove-item',{small:true,data:{id:p.items.indexOf(x)}}):''}</div>`,{acts:true,w:'88px'})],{caption:'Barang dan harga'})}<div class="total-line">${sumInfo.tax?h`<span>PPN ${amount(sumInfo.tax)}</span>`:''}<b>Total ${amount(sumInfo.value)}</b></div>`
}
on('add-item',()=>editItem(setup||current));on('edit-item',(b,d)=>{const p=setup||current;if(!p||(!setup&&(p.delivery||p.billed)))return;editItem(p,+d.id)});
on('remove-item',(b,d)=>{const p=setup||current;if(!p||p.delivery||p.billed)return;confirmAction('Keluarkan barang?',p.items[d.id].name,'Keluarkan',()=>{p.items.splice(+d.id,1);if(p===setup)p.changed=true;else record(p,'mengeluarkan barang');repaint()},true)});
on('edit-info',(b,d)=>{const p=findProject(d.id||current?.id);if(!manage||!p||LJ.ro(p))return;
 const dlg=modal('Ubah data proyek',infoFields(p),h`${closeBtn()}${send('Simpan perubahan')}`,(x,dlg)=>{if(!x.name.trim()||!x.buyer.trim())return warn('Nama dan klien wajib diisi.');if(!LJ.capture(p,x))return;delete x.company;return Bridge.saveProject({...p,...x})},{guard:true,width:640});LJ.bindClient($('form',dlg))
});
on('duplicate',(b,d)=>{const p=findProject(d.id);if(!manage||!p)return;setup=make({scope,name:p.name+' (salinan)',buyer:p.buyer,pic:p.pic,unit:p.unit,channel:p.channel,tax:p.tax,items:structuredClone(p.items),changed:true});stepN=0;go('baru')});
// PALAPA item grid with this supplier's catalogue, single selling price and project tax.
const gridTarget=()=>$('#setup')&&stepN===1?setup:$('#edit-goods')?goodsDraft:null;
const catalogue=p=>Warehouse.allGoods().filter(x=>x.org===p.scope&&x.active!==false);
const gridQty=x=>Tools.minor(x.n);
const goodNumber=x=>gridQty(x)>0&&gridQty(x)<=100000000&&String(x.price).trim()!==''&&Number.isSafeInteger(+x.price)&&+x.price>=0&&+x.price<=99999999999;
const rowAmount=x=>goodNumber(x)?Tools.round(gridQty(x),+x.price):null;
function rowSum(x){
 const n=rowAmount(x);return n==null?'–':Number.isSafeInteger(n)&&n<=99999999999999?rp(n):'Nilai melampaui batas'
}
function gridTotal(p){
 const a=p.items.filter(goodNumber),n=sum(a,rowAmount);
 if(!Number.isSafeInteger(n)||n>99999999999999)return 'Nilai melampaui batas';
 const gross=figures(p,a.map(x=>({...x,n:gridQty(x)/1000,price:+x.price})));
 return h`${gross.tax?h`<span class="small">Subtotal ${rp(gross.base)} · DPP ${rp(gross.dpp)} · PPN ${rp(gross.tax)} · </span>`:''}<span>${rp(gross.value)}</span>`
}
function itemGrid(p){
 const items=p.items;
 const cell=(cls,label,content)=>h`<div class="ig-c ig-${cls}"${at({'data-l':label})}>${content}</div>`;
 const columns=h`<div class="ig-h" aria-hidden="true"><span class="ig-no">No.</span><span class="ig-f">Jenis</span><span>Barang/jasa</span><span>Spesifikasi</span><span class="r">Jumlah</span><span>Satuan</span><span class="r">Harga satuan</span><span class="r">Subtotal</span><span class="r">Tindakan</span></div>`;
 const row=(x,i)=>{
  const name=i+1;
  const input=(k,label,opts={})=>h`<input class="in" data-goods="${k}" name="item-${i}-${k}" aria-label="${label} baris ${name}" value="${x[k]??''}" autocomplete="off" required${at(opts)}>`;
  const number=items.length>1?h`<button class="ig-mv num" type="button" data-pop="move-line" data-id="${i}" aria-label="Pindah baris ${name}" data-tip="Pindahkan baris">${name}</button>`:name;
  const kind=x.service?'Jasa':'Barang';
  return h`<li class="ig-r" data-row="${i}">${cell('no num',null,number)}
   ${cell('f',null,h`<button type="button" class="ig-ph" data-act="item-kind" data-id="${i}" aria-label="${kind} baris ${name}, ubah jenis" data-tip="${kind}">${icon(x.service?'settings':'package')}</button>`)}
   ${cell('n','Barang/jasa',input('name','Barang atau jasa',{list:'grid-products',placeholder:'Nama atau kode',maxlength:180}))}
   ${cell('s','Spesifikasi',h`<textarea class="in" rows="1" data-goods="spec" name="item-${i}-spec" aria-label="Spesifikasi baris ${name}" maxlength="1200" placeholder="Ukuran, bahan, merek">${x.spec||''}</textarea>`)}
   ${cell('q','Jumlah',input('n','Jumlah',{type:'number',min:0.001,max:100000,step:0.001}))}
   ${cell('u','Satuan',input('unit','Satuan',{list:'grid-units',maxlength:40}))}
   ${cell('p','Harga satuan (Rp)',input('price','Harga satuan',{type:'number',min:0,max:99999999999,step:1}))}
   ${cell('t num','Subtotal',rowSum(x))}
   ${cell('a',null,h`${IB('copy','Salin baris '+name,'item-copy',{small:true,data:{id:i}})}${IB('trash','Hapus baris '+name,'item-delete',{small:true,cls:'ib-del',data:{id:i}})}`)}
   </li>`
 };
 return h`<div class="stack-s goods-grid"><div class="row-w"><b class="grow">Rincian barang/jasa</b>${B('Tempel dari Excel','paste-items','clipboard-check','t',{small:true})}</div>
  <datalist id="grid-products">${catalogue(p).map(t=>h`<option value="${t.name}">${t.sku} · ${t.service?'Jasa':t.unit}</option>`)}</datalist>
  <datalist id="grid-units">${[...new Set([...catalogue(p).map(t=>t.unit),'unit','paket','buah','set','rim','lusin','jam','hari'])].map(v=>h`<option value="${v}"></option>`)}</datalist>
  <div class="ig" id="item-grid" role="group" aria-label="Rincian barang dan harga">${items.length?h`${columns}<ol class="ig-b">${items.map(row)}</ol>`:h`<p class="ig-0">${icon('package')}Belum ada barang atau jasa.</p>`}
  <div class="ig-e">${B('Tambah baris','item-add','plus','',{small:true})}${lastDeleted?.p===p?B('Urungkan','item-undo','undo','t',{small:true}):''}${items.length?h`<span class="ig-l">Total</span><b class="ig-sum num" aria-live="polite">${gridTotal(p)}</b>`:''}</div></div></div>`
}
function gridFocus(i,k='name'){
 const el=$('[name="item-'+i+'-'+k+'"]')||$('[data-act=item-add]');
 el?.focus({preventScroll:true});el?.scrollIntoView({block:'nearest'})
}
function redrawGrid(p,i){
 p.changed=true;storeGrid();repaint();gridFocus(i)
}
on('item-add',()=>{const p=gridTarget();if(!p)return;
 p.items.push(item('',1,'unit',''));redrawGrid(p,p.items.length-1)
});
on('item-copy',(_,{id})=>{const p=gridTarget();if(!p?.items[id])return;
 const copy=structuredClone(p.items[id]);delete copy.serverId;p.items.splice(+id+1,0,copy);redrawGrid(p,+id+1)
});
on('item-delete',(_,{id})=>{const p=gridTarget();if(!p?.items[id])return;
 const drop=()=>{const [row]=p.items.splice(+id,1);lastDeleted={p,row,index:+id};clearTimeout(expiryTimer);
  expiryTimer=setTimeout(()=>{lastDeleted=null;$('[data-act=item-undo]')?.remove()},6000);redrawGrid(p,Math.min(+id,p.items.length-1))};
 if(!p.items[id].name)return drop();
 confirmAction('Keluarkan barang?',p.items[id].name,'Keluarkan',drop,true)
});
on('item-undo',()=>{if(lastDeleted?.p!==gridTarget())return;const {p,row,index}=lastDeleted;lastDeleted=null;clearTimeout(expiryTimer);p.items.splice(index,0,row);redrawGrid(p,index)});
openWith('move-line',(b,{id})=>{
 const p=gridTarget(),i=+id;if(!p||p.items.length<2)return;
 pop(b,menu([i>0&&['item-move','Pindah ke atas','arrow-up',i+':-1'],i+1<p.items.length&&['item-move','Pindah ke bawah','arrow-down',i+':1']]))
});
on('item-move',(_,{id})=>{
 const p=gridTarget(),[i,dir]=id.split(':').map(Number);
 if(!p?.items[i]||!p.items[i+dir])return;
 p.items.splice(i+dir,0,p.items.splice(i,1)[0]);redrawGrid(p,i+dir)
});
on('item-kind',(_,{id})=>{
 const p=gridTarget(),x=p?.items[id];if(!x)return;
 if(x.itemId)return tell('Jenis mengikuti barang atau jasa di katalog.');
 x.service=!x.service;redrawGrid(p,+id)
});
function bindGrid(p){
 const grid=$('#item-grid');if(!grid||!p)return;
 const tax=$('#edit-goods [name=tax]');if(tax)tax.onchange=e=>{p.tax=e.target.value;p.changed=true;const b=$('.ig-sum',grid);if(b)b.innerHTML=String(gridTotal(p))};
 const sync=(input,resolve=false)=>{
  const tr=input.closest('[data-row]'),k=input.dataset.goods;
  if(!tr||!k)return;
  const i=+tr.dataset.row,x=p.items[i];
  p.changed=true;x[k]=input.value;
  if(k==='name'){
   const match=catalogue(p).find(t=>norm(t.name)===norm(x.name)||resolve&&[t.sku,t.bc,...t.codes||[]].some(c=>c&&norm(c)===norm(x.name)));
   if(match){
    Object.assign(x,{name:match.name,itemId:match.id,productId:match.id,service:!!match.service,tracked:match.track!==false&&!match.service});
    if(input.value!==match.name)input.value=match.name;
    for(const attr of ['spec','unit','price']){
     const field=$('[data-goods="'+attr+'"]',tr);
     x[attr]=match[attr]??'';field.value=x[attr];clearField(field)
    }
   }else if(x.itemId){delete x.itemId;delete x.productId;delete x.tracked;x.service=false}
   const button=$('.ig-ph',tr),kind=x.service?'Jasa':'Barang';
   button.innerHTML=String(icon(x.service?'settings':'package'));button.dataset.tip=kind;
   button.setAttribute('aria-label',kind+' baris '+(i+1)+(x.itemId?' dari katalog':', ubah jenis'))
  }
  const total=$('.ig-t',tr);total.textContent=rowSum(x);total.classList.toggle('long',total.textContent.length>15);
  $('.ig-sum',grid).innerHTML=String(gridTotal(p));
 };
 grid.oninput=e=>{sync(e.target);storeGrid()};
 grid.onpaste=e=>{const text=e.clipboardData?.getData('text/plain');if(text?.includes('\t')){e.preventDefault();mapPaste(text,p)}};
 const search=$('#grid-scan');
 if(search){
  const hints=$('#grid-hints'),choices=()=>catalogue(p).filter(t=>norm([t.name,t.sku,t.bc,...t.codes||[]].join(' ')).includes(norm(search.value))).slice(0,8);
  const add=(t,amount=1)=>{
   const i=t?p.items.findIndex(x=>x.itemId===t.id):-1;
   if(i>=0)p.items[i].n=Number(p.items[i].n)+amount;
   else{
    const line=t?{itemId:t.id,name:t.name,unit:t.unit,service:t.service,tracked:t.track,price:t.price,spec:t.spec,n:amount}:item(search.value.trim(),1,'','');
    if(!p.items.at(-1)?.name&&p.items.length&&!p.items.at(-1).serverId)p.items.pop();
    p.items.push(line)
   }
   p.changed=true;storeGrid();repaint();const row=p.items[i>=0?i:p.items.length-1];$('#grid-live').textContent=row.name+', jumlah '+fmt(row.n);
   if(t)$('#grid-scan')?.focus();else{const el=$('[name="item-'+(p.items.length-1)+'-unit"]');markField(el,'Isi satuan.')}
  };
  search.onpaste=grid.onpaste;
  search.oninput=()=>{
   const links=choices();hints.hidden=!search.value;
   hints.innerHTML=String(links.length?h`<div class="menu">${links.map(t=>h`<button type="button" data-id="${t.id}">${t.name} · ${rp(t.price)}</button>`)}</div>`:h`<p class="muted">Tidak ada barang yang cocok. Tekan Enter untuk mengisi langsung.</p>`);
   $$('button',hints).forEach(b=>b.onclick=()=>add(links.find(t=>t.id===b.dataset.id)))
  };
  search.onkeydown=e=>{
   if(e.key!=='Enter')return;e.preventDefault();
   const codeText=search.value.trim(),m=codeText.match(/^(?:([1-9][0-9]{0,4})[*])?(.+)$/);if(!m)return;
   const known=catalogue(p).find(x=>[x.sku,x.name,x.bc,...x.codes||[]].some(c=>c&&norm(c)===norm(m[2])));
   if(known)return add(known,Number(m[1]||1));
   if(!choices().length&&/^[A-Z0-9_-]*[0-9][A-Z0-9_-]*$/i.test(m[2]))return modal('Kode belum dikenal',h`<div class="stack"><p>${m[2]}</p>${B('Tambah barang baru','grid-register','plus')}${B('Tautkan ke barang','grid-link','link')}</div>`,closeBtn('Cari manual'));
   add(choices()[0])
  }
 }
 grid.onchange=e=>{if(e.target.dataset.goods==='name')sync(e.target,true)};
 grid.onkeydown=e=>{
  const k=e.target.dataset.goods;
  if(e.key!=='Enter'||!k||k==='spec'&&e.shiftKey)return;
  e.preventDefault();
  const i=+e.target.closest('[data-row]').dataset.row;
  if(k==='name'){
   const scanned=catalogue(p).find(t=>[t.sku,t.bc,...t.codes||[]].some(c=>c&&norm(c)===norm(e.target.value)));
   const prev=scanned?p.items.findIndex((x,n)=>n!==i&&x.itemId===scanned.id):-1;
   if(prev>=0&&!p.items[i].serverId){p.items[prev].n=Number(p.items[prev].n)+1;p.items.splice(i,1);redrawGrid(p,Math.min(prev,p.items.length-1));return}
   sync(e.target,true);gridFocus(i,'n');return
  }
  if(i+1===p.items.length){p.items.push(item('',1,'unit',''));p.changed=true;repaint();gridFocus(i+1);return}
  gridFocus(i+1,k)
 }
}
on('grid-register',b=>{const code=$('#grid-scan').value;closeDialog(b.closest('dialog'),true);LJ.newProduct(code)});
on('grid-link',b=>{const code=$('#grid-scan').value;closeDialog(b.closest('dialog'),true);interactions['master-attach'](null,{code})});
function mapPaste(text,p){
 const lines=text.trim().split(/\r?\n/).map(l=>l.split('\t').map(x=>x.trim()));
 if(!lines.length||lines.length>500||lines.some(x=>x.length>12))return tell('Batasi hingga 500 baris dan 12 kolom.','warn');
 const columns=[['','Lewati'],['name','Nama'],['quantity','Jumlah'],['unit','Satuan'],['unit_price','Harga satuan'],['spec','Spesifikasi']];
 const keys=Array.from({length:Math.max(...lines.map(l=>l.length))},(_,i)=>i),map=[],heading=lines[0].map(s=>({nama:'name',barang:'name',jumlah:'quantity',qty:'quantity',satuan:'unit',harga:'unit_price','harga satuan':'unit_price',spesifikasi:'spec'})[norm(s)]||'');
 let offset=0,ready=[];
 const d=modal('Tempel dari Excel',h`<div class="stack">${heading.includes('name')&&heading.includes('quantity')?B('Gunakan judul kolom','use-cols','check'):''}<div class="fg fg-a">${keys.map(i=>field('c'+i,'Kolom '+(i+1),'',{options:columns}))}</div><div id="paste-lines"></div></div>`,h`${closeBtn()}${send('Tambahkan')}`,()=>{
  if(!ready.length)return;
  if(p.items.at(-1)?.name===''&&!p.items.at(-1).serverId)p.items.pop();
  p.items.push(...ready);p.changed=true;storeGrid();closeDialog(d,true);repaint();tell(ready.length+' baris ditambahkan. Periksa lalu simpan.')
 },{width:720,guard:true});
 const submit=$('[type=submit]',d);
 const decimal=s=>{const t=String(s||'').replace(/^(?:Rp\s*)/i,'');return /^[0-9]{1,3}(?:\.[0-9]{3})+(?:,[0-9]+)?$/.test(t)?t.replaceAll('.','').replace(',','.'):t.replace(',','.')};
 function preview(){
  const rows=[],bad=new Set(),used=map.filter(Boolean),complete=used.includes('name')&&used.includes('quantity')&&used.length===new Set(used).size;
  const td=(invalid,value)=>h`<td${at({'data-bad':invalid?'true':null,class:invalid?'warn-t':null})}>${value}</td>`;
  const html=lines.slice(offset).map((r,i)=>{
   const pick=k=>r[map.indexOf(k)]||'',q=Tools.minor(decimal(pick('quantity'))),price=decimal(pick('unit_price'));
   if(complete&&(!pick('name')||!q||used.includes('unit')&&!pick('unit')||used.includes('unit_price')&&!/^\d{1,11}$/.test(price)))bad.add(i);
   else if(complete)rows.push(LJ.linkItem(p,item(pick('name'),q/1000,pick('unit')||'unit',Number(price),pick('spec'))));
   return h`<tr>${keys.map(k=>td(bad.has(i)&&({quantity:!q,unit_price:!/^\d{1,11}$/.test(price),name:!pick('name'),unit:!pick('unit')})[map[k]],r[k]||''))}</tr>`
  });
  const el=$('#paste-lines',d);
  el.innerHTML=String(h`<div class="tb-scroll" style="overflow:auto" tabindex="0" role="region" aria-label="Pratinjau data"><table class="tb"><thead><tr>${keys.map(k=>h`<th scope="col">Kolom ${k+1}</th>`)}</tr></thead><tbody>${html}</tbody></table></div>${bad.size?h`<label class="row"><input type="checkbox" name="omit">Lewati ${bad.size} baris yang bermasalah</label>`:''}`);
  const apply=()=>{ready=complete&&(!bad.size||$('[name=omit]',d)?.checked)?rows:[];submit.disabled=!ready.length;submit.textContent=ready.length?'Tambahkan '+ready.length+' baris':'Tambahkan'};
  $('[name=omit]',d)?.addEventListener('change',apply);apply()
 }
 keys.forEach(k=>$('[name=c'+k+']',d).onchange=e=>{map[k]=e.target.value;preview()});
 $('[data-act=use-cols]',d)?.addEventListener('click',()=>{offset=1;heading.forEach((v,k)=>{map[k]=v;$('[name=c'+k+']',d).value=v});preview()});preview()
}
function validateGrid(p){
 let issues=0,total=0;
 const fields=$$('[data-row]',$('#item-grid'));
 for(const [i,x] of p.items.entries()){
  const row=fields[i];if(!row)return false;
  const issue=(k,msg)=>{const el=$('[data-goods="'+k+'"]',row);markField(el,'Baris '+(i+1)+'. '+msg,!issues++)};
  if(!x.name.trim())issue('name','Isi nama barang atau jasa.');
  if(!gridQty(x)||gridQty(x)>100000000)issue('n','Masukkan jumlah di atas nol, maksimal 100.000 dengan tiga desimal.');
  if(!x.unit.trim())issue('unit','Isi satuan.');
  if(String(x.price).trim()===''||!Number.isSafeInteger(+x.price)||+x.price<0||+x.price>99999999999)issue('price','Isi harga jual dalam rupiah.');
  else if(goodNumber(x)&&(total+=rowAmount(x))>99999999999999)issue('price','Nilai melampaui batas.');
 }
 if(issues)return false;
 for(const x of p.items){x.name=x.name.trim();x.unit=x.unit.trim();x.n=gridQty(x)/1000;x.price=+x.price;x.spec=(x.spec||'').trim();LJ.linkItem(p,x)}
 return true
}
const canChangeItems=p=>!!p&&manage&&!LJ.ro(p)&&!p.delivery&&!p.billed;
function editGoods(p,add=false){
 if(!canChangeItems(p))return;
 if(!goodsDraft||goodsDraft.id!==p.id||goodsDraft.scope!==p.scope){
  goodsDraft={scope:p.scope,id:p.id,tax:p.tax,items:structuredClone(p.items),before:JSON.stringify(p.items),changed:false}
 }
 if(add){goodsDraft.items.push(item('',1,'unit',''));goodsDraft.changed=true}
 repaint();gridFocus(add?goodsDraft.items.length-1:0)
}
const draftKey=p=>baseKey+'items.'+p.scope+'.'+p.serverId;
function storeGrid(){
 const t=goodsDraft;
 if(!t||!t.changed||!current?.serverId||current.id!==t.id)return;
 const el=$('#grid-changed');if(el)el.hidden=false;
 try{sessionStorage.setItem(draftKey(current),JSON.stringify({v:current.version,at:Date.now(),items:t.items,tax:t.tax}))}catch{}
}
function clearGrid(p){try{sessionStorage.removeItem(draftKey(p))}catch{}}
function restoreGrid(p){
 try{
  const copy=JSON.parse(sessionStorage.getItem(draftKey(p)));if(!copy)return;
  if(copy.v!==p.version||Date.now()-copy.at>86400000||!Array.isArray(copy.items)||copy.items.some(x=>typeof x.name!=='string'||typeof x.unit!=='string'||x.serverId&&!p.items.some(y=>y.serverId===x.serverId)))return clearGrid(p);
  goodsDraft={scope:p.scope,id:p.id,tax:copy.tax,items:copy.items,before:JSON.stringify(p.items),changed:true,restored:true}
 }catch{clearGrid(p)}
}
on('drop-local',()=>{clearGrid(current);goodsDraft=null;repaint()});
function goodsCard(p){
 const edit=canChangeItems(p);
 if(edit&&!goodsDraft&&section==='data')restoreGrid(p);
 if(edit&&goodsDraft?.id===p.id&&goodsDraft.scope===p.scope)return card('Barang & harga',h`<form id="edit-goods" class="stack" novalidate>${goodsDraft.restored?h`<div class="row"><b>Draf dipulihkan</b>${B('Buang draf','drop-local',null,'t')}</div>`:''}
 <label class="find">${icon('scan')}<input type="search" id="grid-scan" class="in" aria-label="Pindai atau ketik kode" placeholder="Nama atau kode" autocomplete="off"></label><div id="grid-hints" hidden></div><p class="sr" role="status" id="grid-live"></p>${field('tax','Pajak',goodsDraft.tax,{options:['Tanpa PPN','Belum termasuk PPN','Sudah termasuk PPN']})}${itemGrid(goodsDraft)}<footer class="v3-actions"><span class="small muted grow" id="grid-changed" ${goodsDraft.changed?'':'hidden'}>Ada perubahan belum disimpan</span>${B('Batal','cancel-goods')}${send('Simpan perubahan','check')}</footer></form>`);
 return card('Barang & harga',goodsTable(p,false),{id:'goods',flush:true,acts:edit?h`${p.items.length?B('Ubah','change-goods','edit','',{small:true}):''}${B('Tambah barang','append-goods','plus','p',{small:true})}`:B('Penawaran',url(p,'dok/PNW'),'file','t',{small:true})})
}
function exitItems(fn){
 if(!goodsDraft||!$('#edit-goods'))return false;
 if(!goodsDraft.changed){goodsDraft=null;return false}
 confirmAction('Buang perubahan?','Perubahan barang dan harga belum disimpan.','Buang perubahan',()=>{clearGrid(current);goodsDraft=null;fn()},true,'Tetap di sini');
 return true
}
on('change-goods',()=>editGoods(current));on('append-goods',()=>editGoods(current,true));
on('cancel-goods',()=>{if(!exitItems(repaint)){goodsDraft=null;repaint()}});
function saveGrid(e){
 e.preventDefault();
 const p=current,t=goodsDraft;
 if(!t||!canChangeItems(p)||t.id!==p.id||t.scope!==p.scope)return;
 if(t.items.length&&t.items.at(-1).name===''&&t.items.at(-1).price===''&&!t.items.at(-1).serverId&&t.items.length>1){t.items.pop();repaint()}
 if(!validateGrid(t))return;
 const latest=load('records',[]).find(x=>x.id===p.id&&x.scope===p.scope);
 if(!latest||JSON.stringify(latest.items)!==t.before||!canChangeItems(latest))return tell('Barang atau status proyek berubah. Buka ulang proyek sebelum menyimpan.','warn');
return Bridge.saveItems(p,t.items,t.tax)
}
function reviewSetup(t){
 const section=(i,label,rows)=>h`<section data-key="ringkas-${i}"><header><h3>${label}</h3>${B('Ubah','correct-step',null,'t',{aria:'Ubah '+label.toLowerCase(),small:true,data:{id:i}})}</header>
 <dl>${rows.filter(Boolean).map(([l,v,wide])=>h`<div${at({class:wide?'w':null})}><dt>${l}</dt><dd>${v}</dd></div>`)}</dl></section>`;
 const sumInfo=figures(t);
 return h`<div class="stp-v">${section(0,'Data utama',[['Nama proyek',t.name,true],['Perusahaan',companies[t.scope].name],['Klien',t.buyer],t.unit&&['Unit',t.unit],t.pic&&['Narahubung',t.pic],['Kanal',t.channel],['Pajak',projectTax(t)]])}
 ${section(1,'Barang & harga',t.items.length?[...t.items.map(x=>[x.name,fmt(x.n)+' '+x.unit+' × '+rp(x.price)+' = '+rp(lineValue(x)),true]),sumInfo.tax&&['PPN',amount(sumInfo.tax)],['Total',amount(sumInfo.value)]]:[['Rincian','Barang dapat ditambahkan di Data proyek.']])}</div>`
}
function creation(){
 if(!manage||!hasActiveCompany())return page('Buat proyek',h`${head('Buat proyek')}${empty('Belum ada perusahaan aktif','Minta Owner mengaktifkan perusahaan Anda sebelum membuat proyek.',B('Daftar proyek','#proyek'))}`,'proyek');
 if(!setup){correcting=false;setup=make({scope:companies[scope].active===false?scopeList().find(([k])=>companies[k].active!==false)[0]:scope,channel:'Reguler',name:'',buyer:''});stepN=0}
 const t=setup,steps=[{label:'Data utama',sub:'Nama, perusahaan, dan klien'},{label:'Barang & harga',sub:'Rincian penawaran',text:'Boleh dilengkapi nanti di Data proyek.'},{label:'Periksa',sub:'Lalu buat proyek',title:'Periksa sebelum dibuat'}];
 const body=stepN===0?infoFields(t,true):stepN===1?itemGrid(t):reviewSetup(t);
 const foot=h`${stepN?B('Kembali','previous-step'):B('Batal','#proyek')}<span class="stp-e"></span>${send(stepN===2?'Buat proyek':correcting?'Periksa kembali':'Lanjutkan',null,'p',stepN===2?'A-PRJ-01':'')}`;
 return page('Buat proyek',h`<div class="stp-pg">${head('Buat proyek',{crumb:crumb([['Daftar proyek','#proyek'],['Buat proyek']])})}<form id="setup" novalidate>${U.steps({now:stepN,done:stepN,list:steps,body,foot,state:i=>i===stepN?'now':i<stepN?'done':'next',act:'step'})}</form></div>`,'proyek')
}
function readSetup(){
 const form=$('#setup');if(!setup||!form||stepN!==0)return;
 const values=Object.fromEntries(new FormData(form));
 for(const k of ['name','unit','pic','channel','buyer'])if(k in values)setup[k]=values[k];
 if(canScope(values.company)&&values.company!==setup.scope){
  setup.scope=values.company;setup.tax=defaultTax(setup.scope);
  form.elements.tax.disabled=!isPkp(setup.scope);form.elements.tax.value=setup.tax
 }else if(values.tax&&isPkp(setup.scope))setup.tax=values.tax;
 setup.changed=true
}
function toStep(n){
 if(!setup||!$('#setup'))return;
 if(stepN===0){
  readSetup();
  let errors=0;
  for(const [name,msg] of [['name','Isi nama proyek.'],['buyer','Isi nama klien.']]){
   const el=$('#setup').elements[name];setup[name]=String(setup[name]||'').trim();
   if(!setup[name])markField(el,msg,!errors++)
  }
  if(errors)return;
  for(const k of ['pic','unit'])setup[k]=(setup[k]||'').trim()
 }
 if(stepN===1&&n>1&&!validateGrid(setup))return;
 if(n<3){
  if(n===2&&stepN===0&&setup.items.some(x=>!goodNumber(x)||!x.name.trim()||!x.unit.trim()))n=1;
  correcting=correcting&&n!==2;stepN=n;repaint();
  $('.stp-h h2')?.focus({preventScroll:true});$('.stp-b')?.scrollIntoView({block:'start'});return
 }
 if(!manage||!canScope(setup.scope)||LJ.ro(setup))return tell('Pilih perusahaan aktif.','warn');if(!LJ.capture(setup,setup))return;for(const row of setup.items)LJ.linkItem(setup,row);
return Bridge.saveProject({...setup,tax:projectTax(setup)})
}
on('correct-step',(_,{id})=>{correcting=true;toStep(+id)});
on('step',(b,d)=>{correcting=false;toStep(+d.n)});on('previous-step',()=>{correcting=false;toStep(stepN-1)});
on('paste-items',()=>modal('Tempel dari Excel',field('rows','Nama, jumlah, satuan, harga (Rp)','',{area:true,rows:6,limit:7500,required:true,note:'Pisahkan setiap kolom dengan tab. Satu barang per baris.'}),h`${closeBtn()}${send('Tambahkan')}`,(v,d)=>{
 const items=v.rows.trim().split(/\r?\n/).map(r=>r.split('\t').map(t=>t.trim()));if(items.some(x=>x.length!==4||!x[0]||!x[2]||!Tools.minor(x[1])||!/^\d{1,10}$/.test(x[3])))return warn('Periksa nama, jumlah, satuan dan harga dalam rupiah.');
 const p=gridTarget()||current;if(!p||p===current&&!canChangeItems(current))return;const add=items.map(([a,n,u,c])=>LJ.linkItem(p,item(a,Tools.minor(n)/1000,u,+c)));if(sum(p.items.filter(goodNumber),rowAmount)+sum(add,lineValue)>99999999999999)return warn('Nilai melampaui batas.');
 p.items.push(...add);if(p!==setup&&p!==goodsDraft)record(p,'menambahkan rincian barang');else p.changed=true;storeGrid();closeDialog(d,true);repaint()
},{guard:true}));
function guard(to,fn){
 if(AppData.guardDesign?.(to,fn))return true;
 if(Warehouse.guardStock(fn)||exitItems(fn))return true;
 if(!setup||!$('#setup')||to==='#baru'||bypass)return false;
 focusNew=to==='#proyek';
 if(!setup.changed){setup=null;return false}
 confirmAction('Perubahan belum disimpan','Keluar dari pembuatan proyek dan buang isian?','Buang perubahan',()=>{setup=null;stepN=0;correcting=false;bypass=true;fn();bypass=false},true,'Tetap di sini');return true
}

function work(p,key,content){
 const t=areas.find(x=>x[0]===key);if(!t)return denied();
 const navs=areas.map(([id,label])=>({key:id,label,href:url(p,id==='docs'?'':id)}));
 return page(p.name,h`${U.sectionNav(navs,key)}${content}${key==='data'&&!path[3]?AppData.packControls?.(p):''}`,'proyek',{project:p.id})
}
function setContext(p){
 if(path[2]!=='dok')whichEditor='';current=p;const id=path[2]||'docs';section=id==='dok'?'docs':id;docKey=id==='dok'?path[3]:'';
 if(choiceProject!==p.id){docPick=null;choiceProject=p.id;docTerm='';docFilter='all';pageIndex=0;zoom='page';half='isi'}
 visit(p);save('personal:resume:'+p.scope+':'+p.id,path.slice(2).join('/'));
 context={meta:org().code+' · '+p.buyer,actions:h`<span class="prs-btn self-indicator" title="${user.name}">${avatar(user.name)}</span>${B(docKey?'Cek isian':'Cek kesiapan','ready','clipboard-check','',{small:true,cls:'bn-b',aria:docKey?'Cek isian':'Cek kesiapan'})}${IB('info','Ringkasan proyek','project-info',{cls:'m-hide',pop:'project-info'})}`}
}
// Native grouped rows stay in place while selecting. Only supplier documents can be batched.
let docPick=null;
const docMatches=x=>(docFilter==='all'||(docFilter==='need'&&!x.done)||(docFilter==='done'&&x.done)||(x.kind===docFilter)||(docFilter==='draft'&&x.draft))&&norm([x.name,x.key,x.why].join(' ')).includes(norm(docTerm));
function docSelection(p,f){
 const active=!!docPick&&docPick.scope===p.scope&&docPick.project===p.id;
 const shown=f.items.filter(docMatches),eligible=active?shown.filter(x=>LJ.batchOptions(p,x).some(Boolean)):[];
 const allowed=new Set(eligible.map(x=>x.key));
 if(active)for(const key of docPick.selected)if(!allowed.has(key))docPick.selected.delete(key);
 U.v3DocSelection={active,selected:active?docPick.selected:new Set(),can:key=>allowed.has(key),next:f.first?.key||null};
 return {active,eligible,shown}
}
function pickedBar(p,f){
 const {eligible}=docSelection(p,f),chosen=eligible.filter(x=>docPick.selected.has(x.key)),n=chosen.length,total=eligible.length;
 const permitted=i=>n>0&&chosen.every(x=>LJ.batchOptions(p,x)[i]);
 const act=(label,ic,id,i)=>B(label,'batch-doc',ic,'',{small:true,disabled:!permitted(i),data:{id}});
 return h`<div class="selbar" role="region" aria-label="Dokumen yang dipilih">${IB('x','Selesai memilih','pick-end')}<b class="num" role="status">${fmt(n)} dari ${fmt(total)} dipilih</b>
 ${n<total?h`<button type="button" class="lnk" data-act="pick-all">Pilih semua ${fmt(total)}</button>`:''}
 <div class="push row">${!LJ.ro(p)?h`${act('Buat draf','file-plus','draft',0)}${act('Terbitkan','check','final',1)}`:''}${act('Unduh ZIP','download','pack',2)}</div></div>
 ${!total?h`<p class="muted small batch-hint">Belum ada dokumen yang bisa dipilih.</p>`:n&&!permitted(0)&&!permitted(1)&&!permitted(2)?h`<p class="muted small batch-hint">Pilih dokumen dengan tindakan yang sama.</p>`:''}`
}
function clearPick(){docPick=null;U.v3DocSelection=null}
on('select-doc',()=>{
 if(!current||section!=='docs'||docKey)return;
 docPick={project:current.id,scope:current.scope,selected:new Set()};
 repaint();$('.selbar .ib')?.focus({preventScroll:true})
});
on('pick-end',()=>{clearPick();repaint();$$('[data-act=select-doc]').find(x=>x.offsetWidth)?.focus({preventScroll:true})});
on('pick-all',()=>{
 if(!current||!docPick)return;
 const s=docSelection(current,plan(current));if(!s.active)return;
 for(const x of s.eligible)docPick.selected.add(x.key);
 repaint();$('.selbar .ib')?.focus({preventScroll:true})
});
on('v3-check',(b,{id})=>{
 if(!docPick||!U.v3DocSelection?.active||!U.v3DocSelection.can(id))return;
 const sel=docPick.selected;
 if(sel.has(id))sel.delete(id);else sel.add(id);
 const row=b.closest('.dr');row.classList.toggle('on',sel.has(id));
 $('#batch-bar').innerHTML=String(pickedBar(current,plan(current)));
 Languages.apply($('#batch-bar'));
 // The page dispatcher cancels the native checkbox click. Set its final state afterwards.
 requestAnimationFrame(()=>{b.checked=sel.has(id)})
});
function docGroup(p){
 const f=plan(p),q=norm(docTerm),matches=docMatches;
 const {active}=docSelection(p,f);
 const sections=f.stages.map(g=>{
  const list=g.tasks.filter(x=>x.key!=='items'&&matches(x));if(!list.length)return null;
  const isOpen=active||q||docFilter!=='all'||(openState[p.id+'-'+g.key]??(g.done!==g.total||g.tasks.some(x=>x.draft)||f.first?.stage===g.key));
  const show=list.map(x=>{
   const why=x.locked?x.reason:x.optional&&!x.done&&!x.why.includes('Opsional')?(x.why?x.why+' · ':'')+'Opsional':x.why;
   const available=active?LJ.batchOptions(p,x):null;
   const explain=active?!available[1]:!x.locked&&['BAST','BAPB'].includes(x.key);
   const note=explain&&x.draft&&!LJ.ro(p)?LJ.valid(p,x.key,x.draft):'';
   return U.docRow({...x,why:note||why,
    action:active||x.locked||LJ.ro(p)||x.final&&!x.draft?'':B(x.act,x.skipped?'skip-doc':x.href,null,f.first?.key===x.key?'p':'t',{small:true,aria:x.act+' '+x.name,data:{id:x.key}}),
    menu:active?'':LJ.rowTools(p,x)})
  });
  return U.group(p,{...g,show},!!isOpen)
 }).filter(Boolean);
 return sections.length?h`<div class="dl dl-p ${active?'pick':''}">${sections}</div>`:empty('Dokumen tidak ditemukan','Coba gunakan kata lain atau hapus filter.',B('Hapus filter','clear-doc'),'search')
}
function documents(p){
 const f=plan(p),selected=docSelection(p,f).active,tools=selected?h`<div id="batch-bar">${pickedBar(p,f)}</div>`:bar(h`${find('Cari nama, kode, atau nomor','doc-q',docTerm)}${pick('doc-filter','Tampilkan',[['all','Semua ('+f.items.length+')'],['need','Belum selesai'],['draft','Draf'],['done','Selesai'],['receive','Dari klien'],['joint','Bersama klien'],['generate','Dibuat pemasok']],docFilter)}`,h`${LJ.ro(p)?'':h`<span class="ds-wide">${B('Tambah dokumen','extra-doc','plus')}</span><span class="ds-narrow">${IB('plus','Tambah dokumen','extra-doc')}</span>`}${h`<span class="ds-wide">${B('Pilih','select-doc','list-checks','',{aria:'Pilih beberapa dokumen'})}</span><span class="ds-narrow">${IB('list-checks','Pilih beberapa dokumen','select-doc')}</span>`}`);
 return work(p,'docs',Tools.body(LJ.ro(p)?LJ.locked(p):'',bodyCard(h`<div id="doc-list">${docGroup(p)}</div>`,tools)))
}
on('stage',(b,d)=>{const k=current.id+'-'+d.k;if(docTerm||docFilter!=='all'){const el=b.closest('section'),list=$('ol',el);if(list){list.hidden=!list.hidden;b.setAttribute('aria-expanded',String(!list.hidden))}return}openState[k]=!d.o;$('#doc-list').innerHTML=String(docGroup(current));$('#tahap-'+d.k+' button')?.focus({preventScroll:true})});
on('clear-doc',()=>{clearPick();docTerm='';docFilter='all';repaint()});
function revealAdded(p,added){
 if(current!==p)return;
 for(const x of added)openState[p.id+'-'+x.stage]=true;
 if(docFilter!=='all'||docTerm){docFilter='all';docTerm=''}
 repaint();
 const row=$('.dl .dr[data-key="'+CSS.escape(added[0].key)+'"]');
 row?.scrollIntoView({block:'nearest'});$('.nm',row||document)?.focus({preventScroll:true})
}
const activeDoc=key=>current&&plan(current).items.find(x=>x.key===key);

on('skip-doc',(b,d)=>{const x=activeDoc(d.id);if(!x?.optional||x.final||LJ.ro(current))return;
 if(x.skipped)return Bridge.skip(current,x.key,'');
 modal('Lewati dokumen',field('reason','Alasan','',{area:true,required:true}),h`${closeBtn()}${send('Lewati')}`,(v)=>Bridge.skip(current,x.key,v.reason))
});
on('delete-draft',(b,d)=>{const key=d.id||docKey,x=current?.drafts[key];if(!x)return;confirmAction('Hapus draf?',titles[key],'Hapus draf',()=>Bridge.removeDraft(current,key),true)});
function readyState(p){
 const f=plan(p);return h`<div class="stack">${identity(p,true)}${f.first?h`<div class="row"><div class="grow"><b>Langkah berikutnya</b><p>${f.first.title}</p></div>${B('Buka',f.first.href,'arrow-right','p')}</div>`:''}${f.stages.map(g=>h`<div><b>${g.label}</b><ul class="rws">${g.tasks.map(t=>h`<li><a class="rw" href="${t.href}">${U.sign(t.state)}<span class="grow"><b>${t.title}</b><small>${t.why||t.label||''}</small></span><small>${t.optional?'Opsional':'Wajib'}</small></a></li>`)}</ul></div>`)}</div>`
}
on('ready',()=>{if(editor){if(!finalDoc&&Docs.change(current,docKey,editor).length)return interactions['source-refresh']();const gaps=missing(editor);if(gaps.length)return modal('Cek isian',h`<ul class="rws">${gaps.map(x=>h`<li class="rw"><div class="grow"><b>${x.name}</b><small>${x.why}</small></div>${B('Lengkapi','go-gap','arrow-right','t',{data:{key:x.key}})}</li>`)}</ul>`,closeBtn('Tutup'));return modal('Isian lengkap',facts([['Dokumen',titles[docKey]],['Data perusahaan',org().name],['Klien',current.buyer],['Barang',current.items.length+' baris'],['Penanda tangan',editor.sign||'–'],['Status',finalDoc?'Terbit':'Pratinjau']]),closeBtn('Tutup'))}modal('Kesiapan proyek',readyState(current),closeBtn('Tutup'),null,{width:580})});
const identity=(p,status=false)=>facts([['Nomor proyek',p.id],status&&['Status',p.closed||(p.order?'Berjalan':'Penawaran')],['Perusahaan',org().name],['Klien',p.buyer],['Unit',p.unit||'–'],['Narahubung',p.pic||'–'],['Kanal',p.channel],['Pajak',p.tax],['Nilai proyek',amount(total(p))]]);
openWith('project-info',b=>{
 const p=current;if(!p||!findProject(p.id))return;
 pop(b,h`<div class="pop-h"><h2>${p.name}</h2></div><div class="pop-b">${identity(p,true)}</div>${menu([[url(p,'data'),'Data proyek','arrow-right']])}`,{title:'Ringkasan proyek',align:'end',cls:'project-summary',width:350})
});
let wkOpen={},historyKey='';
function historyContent(p,key){
 const versions=p.versions[key]||[],official=p.issued[key],draft=p.drafts[key];
 return h`<div class="stack"><b>${titles[key]}</b>${draft?h`<p>${st('Draf','draf')} ${dateID(draft.date)}</p>`:''}${official?facts([['Versi asli',official],['Status','Terbit']]):''}${versions.map((x,i)=>h`<div class="row"><span class="grow">Versi ${i+1}<br><small>${x.stamp}${x.void?' · Batal':''}</small></span>${B('Buka','snapshot',null,'',{small:true,data:{id:i,k:key}})}</div>${AppData.compareVersions(p,key,i)}${AppData.signedHistory(p,key,x,i)}`)}${!versions.length&&!official&&!draft?empty('Belum ada versi','',null,'history'):''}</div>`
}
function hidePanel(){
 $$('.wp,.wp-b').forEach(n=>n.remove());const host=$('.pgw');if(!host)return;host.classList.remove('pgw-kartu','pgw-lembar');$$('.pgw > main,.pgw > .top,.shell>.side').forEach(el=>el.inert=false);
 const key=$('.pk');if(key){key.classList.remove('on');key.setAttribute('aria-expanded','false');key.setAttribute('aria-label','Buka panel kerja');key.dataset.tip='Buka panel kerja'}
}
function displayPanel(mode='stages'){
 if(!current||!context)return;const prev=$('.wp-c')?.scrollTop||0;hidePanel();panel=mode;
 const phone=innerWidth<=640,p=current,f=plan(p),type=phone?'lembar':'kartu',hide=!!load('hide-'+p.id,false),at=docKey||historyKey;
 const focused=f.items.find(x=>x.key===at),now=focused?.stage||f.first?.stage,open=k=>wkOpen[p.id+k]??k===now;
 const groups=f.stages.filter(s=>!hide||s.tasks.some(t=>!t.done));
 const list=()=>h`${U.progress(p,f,hide)}${groups.length?h`<ol class="wk">${groups.map(s=>U.stage(p,s,role,{at,first:f.first,open,hide}))}</ol>`:h`<p class="muted wk-0">Semua pekerjaan selesai.</p>`}`;
 const tabList=[{k:'stages',label:'Tahapan',body:list},...(at?[{k:'versions',label:'Riwayat versi',body:()=>historyContent(p,at)}]:[])];
 const content=U.workPanel({tabs:tabList,no:p.id,meter:()=>U.meter(f.count.done,f.count.total)},type,tabList.find(x=>x.k===mode)||tabList[0],k=>'#panel-'+k);
 const pg=$('.pgw');pg.classList.add('pgw-'+type);pg.insertAdjacentHTML('beforeend',String(content));
 $$('.wp .tabs a').forEach(a=>{a.dataset.act='panel-switch';a.dataset.id=a.hash.slice(7)});const key=$('.pk');if(key){key.classList.add('on');key.setAttribute('aria-expanded','true');key.setAttribute('aria-label','Tutup panel kerja');key.dataset.tip='Tutup panel kerja'}
 if(phone)$$('.pgw > main,.pgw > .top,.shell>.side').forEach(el=>el.inert=true);
 U.bind();$('.wp-c').scrollTop=prev;$('.wp-h .ib,.wk-h .ib')?.focus({preventScroll:true})
}
on('panel',()=>{if(panel){closePanel();$('.pk')?.focus()}else displayPanel()});on('panel-switch',(b,d)=>displayPanel(d.id));
on('doc-history',(b,d)=>{historyKey=d.id||docKey;displayPanel('versions')});
on('wk-hide',b=>{save('hide-'+current.id,b.checked);displayPanel();$('.wk-f input').focus({preventScroll:true})});
on('wk-open',(b,d)=>{wkOpen[current.id+d.k]=!d.o;const target=$('#tahap-'+d.k);if(!d.o&&target){openState[current.id+'-'+d.k]=true;$('#doc-list').innerHTML=String(docGroup(current));$('#tahap-'+d.k)?.scrollIntoView({block:'nearest'})}displayPanel();$('.wk-b[data-k="'+d.k+'"]')?.focus({preventScroll:true})});

let drawing=null,docRenderState='',whichEditor='',textMode=false,finalDoc=false,editLocal=false,attachments=new Map();
function template(p,key){
 const action={
  PNW:'Bersama surat ini kami mengajukan penawaran harga atas barang dan jasa berikut.',
  BAST:'Pihak pertama menyerahkan dan pihak kedua menerima barang sebagaimana rincian di bawah ini.',
  BAPB:'Pemeriksaan dilakukan bersama atas barang yang telah diterima. Hasil pemeriksaan dicatat di bawah ini.',
  SJ:'Mohon diterima barang berikut dalam keadaan baik.',
  SPP:'Kami mengajukan permintaan pembayaran atas tagihan terlampir.',
  KW:'Telah diterima dari pihak yang disebutkan di bawah ini.',KWP:'Telah diterima pembayaran atas tagihan yang tercantum di bawah ini.',LKW:'Rincian kuitansi terlampir.',
  INV:'Rincian penagihan atas barang yang diserahkan.',NOTA:'Rincian pembelian.',PO:'Pesanan berikut disampaikan kepada pemasok.'
 };
 const c=companies[p.scope],t=LJ.stamp(c,key),f=p.facts||{},date=datestring(),client=LJ.get('klien',p.scope).find(x=>x.name===p.buyer),joint=['BAST','BAPB'].includes(key);
 return Docs.init(p,key,{date,place:c.office.split(',')[0],contact:key==='BAPB'?f.team||p.receiver||p.pic:f.receiver||p.receiver||p.pic||'',position:key==='BAPB'?f.teamPost||'':f.receiverPost||'',body:action[key]||'',sign:t.name,post:t.post,notes:'',address:key==='PNW'?client?.address||client?.city||p.unit||'':key==='SJ'?f.location||p.unit||'':'',valid:LJ.plus(date,c.valid??30),term:(c.valid??30)+' hari',result:'',due:p.due||LJ.plus(date,c.days??14),payer:'client',file:'',...p.drafts[key]})
}
function fieldsFor(e){
 const joint=['BAST','BAPB'].includes(docKey);
 return Bridge.fields(current,docKey,e,joint)
}
function missing(e){
 if(finalDoc)return [];
 const result=[...fieldsFor(e),['sign','Penanda tangan']].filter(([id,label,o])=>o?.required!==false&&!String(e[id]||'').trim()).map(([key,name])=>({key,name,why:'Wajib, belum diisi'}));
 const client=registry.clients.find(x=>x.id===current.clientId);
 if(docKey==='PNW'){
  for(const [key,name] of Object.entries({legalForm:'Bentuk usaha perusahaan',office:'Alamat perusahaan',city:'Kota perusahaan',phone:'Telepon perusahaan',email:'Email perusahaan'})){
   if(!org()[key]?.trim())result.push({key:'company-'+key,name,why:'Lengkapi identitas di Pengaturan perusahaan.'});
  }
  if(!current.items.some(x=>x.price>0))result.push({key:'goodPrice',name:'Barang dengan harga',why:'Isi harga jual di Data proyek.'})
 }
 if(['PNW','INV'].includes(docKey)&&client&&!client.address?.trim()&&!client.units?.some(u=>String(u.id)===String(current.unitId)&&u.address?.trim()))result.push({key:'clientAddress',name:'Alamat klien',why:'Isi alamat di Data master.'});
 if(docKey==='INV'&&!LJ.selected(current)?.bank)result.push({key:'invoiceBank',name:'Rekening bank tagihan',why:org().banks.some(x=>x.active)?'Pilih rekening di draf tagihan.':'Owner perlu menambahkan rekening di Pengaturan perusahaan.'});
 if(docKey==='BAPB'&&!current.facts?.team)result.push({key:'teamFact',name:'Tim pemeriksa',why:'Lengkapi Data untuk dokumen.'});
 if(docKey==='BAPB'&&e.result==='with_notes'&&!e.resultNote?.trim())result.push({key:'resultNote',name:'Catatan pemeriksaan',why:'Uraikan catatan pemeriksaan.'});
 if(['BAST','BAPB'].includes(docKey)&&Array.isArray(e.scope)&&!e.scope.length)result.push({key:'deliveryScope',name:'Cakupan pengiriman',why:'Pilih pengiriman yang telah diterima.'});
 if(docKey==='BAST'&&!current.facts?.receiver)result.push({key:'receiverFact',name:'Nama pejabat penerima',why:'Lengkapi Data untuk dokumen.'});
 return result
}

function privateEntry(p,x){
 const back=url(p),ext=x.kind==='external',receive=x.kind==='receive',confirmed=x.kind==='confirm';
 const reason=()=>x.key==='PNW'||!p.items.length?url(p,'data/barang'):x.key==='SJ'?url(p,'dok/ORDER'):['RCV','BAPB','BAST','INV','NOTA'].includes(x.key)?url(p,'kirim'):url(p,'tagihan');
 let body,cta='';
 if(x.skipped){body=empty('Dokumen dilewati',x.why,B('Pulihkan','skip-doc',null,'p',{data:{id:x.key}}),'skip')}
 else if(x.locked){body=empty('Belum bisa dilanjutkan',x.reason,B(!p.items.length?'Lengkapi barang':'Buka langkah terkait',reason(),null,'p'),'lock')}
 else if(confirmed){body=facts([['Klien',p.buyer],['Status',x.label],['Penerima',p.receiver],['Tanggal',dateID(p.receivedAt)]]);cta=x.final?B('Buka pengiriman',url(p,'kirim')):B('Konfirmasi diterima','receive','check','p')}
 else if(receive||ext){const src=p.proofs[x.key];body=h`<div class="stack">${facts([['Asal',ext?'Penerbit eksternal':p.buyer],['Nomor',receive?p.order:src?.no],['Tanggal',dateID(src?.date)],['Berkas',src?.name||'–']])}<p class="muted">${ext?'Faktur pajak diterbitkan di luar aplikasi.':'Pesanan dibuat oleh klien.'}</p></div>`;cta=B(src?'Catat versi baru':'Catat berkas','record-file','upload','p')}
 return page(x.name,h`${head(x.name,{crumb:crumb([['Dokumen',back],[x.name]]),acts:cta})}${card('',body)}`,'proyek',{project:p.id})
}
function docPage(p){
 const x=activeDoc(docKey);if(!x)return denied();
 const selected=requested(p,x.key),published=selected?selected.status!=='draft':x.final&&(!x.draft||LJ.ro(p));
 if(!selected&&(!['generate','joint'].includes(x.kind)||x.locked||x.skipped))return privateEntry(p,x);
 if(whichEditor!==route||!!finalDoc!==!!published){U.split.off=false;half=published?'lembar':'isi';zoom='page';pageIndex=0;textMode=false;whichEditor=route}
 finalDoc=published;editLocal=!!version(p,x.key);
 editor={...template(p,x.key),...finalDoc&&editLocal?version(p,x.key).fields:{}};
 const left=editorForm(p,x),right=editorStage(),navs=plan(p).items.filter(t=>!t.skipped),i=navs.findIndex(t=>t.key===docKey);
 const nav=(at,ic,title)=>IB(ic,navs[at]?title+' '+navs[at].name:'Tidak ada '+title.toLowerCase(),navs[at]?.href,{small:true,disabled:!navs[at]});
 const step=h`<div class="row nx">${nav(i-1,'chev-left','Sebelumnya')}<span class="muted small num nx-n">${i+1}/${navs.length}</span>${nav(i+1,'chev-right','Berikutnya')}</div>`;
 const gaps=missing(editor),goButton=primaryButton(),download=B(finalDoc?'Unduh':'Unduh draf','pdf','download',finalDoc?'p':'',{end:'chev-down',data:{action:'A-DOC-08'}});
 const state=h`${docKey==='PO'&&registry.document?.drift?st('Berbeda dengan data pembelian','warn'):''}${st(finalDoc?(version(p,x.key)?.void?'Dibatalkan':version(p,x.key)?.archived?'Versi lama':'Terbit'):'Draf',finalDoc?'ok':'draf')}<span class="svd muted small">${finalDoc?version(p,x.key)?.number:editor.dirty?'Belum disimpan':editor.serverId?'Draf tersimpan':'Belum disimpan'}</span>`;
 const full=U.docFrame({side:half,sides:finalDoc?['Keterangan','Pratinjau']:['Isian','Lembar'],flag:gaps.length?'belum lengkap':null,back:docKey==='PO'?['pembelian','#pembelian/'+p.purchase]:['daftar dokumen',url(p)],name:x.name,code:x.key,state,step,two:finalDoc?goButton:'',go:finalDoc?download:h`${download}${goButton}`,menu:more('edit-menu',docKey),left,right,read:finalDoc,steps:gaps,need:finalDoc?null:gaps.length,kinds:gaps.length,fid:docKey});
 return page(x.name,full,'proyek',{project:p.id,cls:'flush'})
}
const primaryButton=()=>{
 if(finalDoc)return user.correct&&!LJ.ro(current)&&!version(current,docKey)?.archived&&!version(current,docKey)?.void&&!current.drafts[docKey]?B(docKey==='LKW'?'Revisi kuitansi':'Buat revisi','revise','edit'):B('Riwayat versi','doc-history','history');
 if(Docs.change(current,docKey,editor).length)return B('Tinjau perubahan','source-refresh','refresh','p',{cls:'review-source'});
 const n=missing(editor).length;
 if(!user.finalize&&!n)return B('Simpan draf','save-draft','save','p');
 if(docKey==='LKW'&&!n)return B('Buka kuitansi',url(current,'dok/KW'),'arrow-right','p');
 return B(n?'Lengkapi '+n+' isian':'Terbitkan','final',n?'edit':'check','p',{data:{action:'A-DOC-06'}})
};
function editorForm(p,x){
 if(finalDoc&&version(p,x.key))return AppData.issuedInfo(p,x,editor);
 const extra=(ic,title,sub,body,id)=>h`<details class="grp" data-key="${id}"><summary>${icon(ic)}<h2>${title}</h2><span class="push small muted clip">${sub}</span></summary><div class="fg">${body}</div></details>`;
 const include=(id,title,o)=>field(id,title,editor[id],{required:true,full:true,readonly:finalDoc,disabled:finalDoc&&!!o?.options,...o});
 const fields=fieldsFor(editor),gaps=missing(editor),sign=include('sign','Nama penanda tangan',{options:[['','Pilih penanda tangan'],...org().signers.filter(x=>x.active).map(x=>[x.name,x.name+' · '+x.post])],from:org().post}),from=docKey==='PO'?LJ.purchaseOf(p)?.supplier||p.vendor||'Supplier':p.buyer;
 return h`<div class="stack" id="native-fields">${AppData.sourceReview(p,x,editor,finalDoc)}${finalDoc?AppData.signedArea(p,x.key):''}<section class="grp"><div class="grp-h">${icon('edit')}<h2>${finalDoc?'Isi dokumen':'Diisi di dokumen ini'}</h2><span class="push small warn-t" id="gap-count">${gaps.length?B(gaps.length+' belum terisi','first-gap',null,'t',{small:true}):''}</span></div><div class="fg">${fields.map(([key,label,o])=>include(key,label,o))}
 ${['BAST','BAPB'].includes(docKey)?h`<fieldset id="delivery-scope" class="full stack-s"><legend>Cakupan pengiriman</legend>
 ${p.deliveries.filter(t=>t.status==='received').map(t=>h`<label class="ck"><input type="checkbox" data-delivery="${t.serverId}"${at({checked:editor.scope?.includes(t.serverId)??true})}>${t.service?'Serah terima jasa':'Surat Jalan'} ${t.id}</label>`)}
 ${docKey==='BAST'?h`<label class="ck"><input type="checkbox" id="show-values"${at({checked:editor.showValues})}>Tampilkan nilai</label>`:''}
 <button type="button" class="btn t" data-act="ref-facts">Data untuk dokumen</button></fieldset>`:''}</div></section>
 ${extra('list','Isian lain','1 opsional',field('notes','Catatan',editor.notes,{optional:true,full:true,area:true,readonly:finalDoc,limit:300}),'optional')}
 ${extra('link','Data proyek','Terisi otomatis',h`<div class="full">${facts([['Proyek',p.name],[docKey==='PO'?'Pemasok':'Klien',from],['Perusahaan',org().name],['Tanggal terima',dateID(p.receivedAt)]])}${AppData.linkedVariables(p,editor)}${docKey==='PO'?B('Pembelian','#pembelian/'+p.purchase,'external','',{small:true}):B('Data proyek',url(p,'data'),'external','',{small:true})}</div>`,'data')}
 ${extra('sign','Penanda tangan',editor.sign||'Wajib',sign,'sign')}
 ${p.standalone?'':extra('upload','Lampiran',p.files.length?p.files.length+' berkas':'Tidak ada',h`<div class="full stack-s">${B('Berkas masuk',url(p,'berkas'),'upload')}</div>`,'attachment')}</div>`
}
function editorStage(){return h`<section class="stage"><div class="stage-h">${finalDoc?'':segment([['edit','Edit teks'],['view','Pratinjau']],textMode?'edit':'view','mode-doc')}<span class="row pgs" id="page-bar"></span><span class="push"></span><span class="row zm">${IB('minus','Perkecil','zoom-out',{small:true})}${B('Pas',null,null,'t',{pop:'zoom',small:true,end:'chev-down',cls:'scale-label'})}${IB('plus','Perbesar','zoom-in',{small:true})}</span></div><div class="stage-b"><div class="paper mark" id="pages" tabindex="0"></div></div></section>`}

function wrapWords(s,n){
 const out=[];let row='';for(const word of String(s||'').split(/\s+/)){
 if((row+' '+word).length>n&&row){out.push(row);row=''}
 if(word.length>n){let rest=word;while(rest.length>n){out.push(rest.slice(0,n));rest=rest.slice(n)}row=rest}else row+=(row?' ':'')+word
 }if(row)out.push(row);return out
}
function docPages(p,key,e={},issued=false,previewSpec=null){
 const c=companies[p.scope],spec=previewSpec||Docs.spec(key,p.scope,e.templateVersion),landscape=spec?.orientation==='landscape';
 if(previewSpec){
  p=structuredClone(p);issued=false;
  const signer=(c.signers||[]).find(z=>z.id===spec.signer&&z.active)||LJ.stamp(c,key);
  e={place:c.office?.split(',')[0],...e,sign:signer.name,post:signer.post,date:e.date||datestring(),body:spec.body||'',localNo:''};
  for(const f of spec.fields||[])if(e[f.id]==null)e[f.id]=f.initial||''
 }
 const joint=['BAST','BAPB'].includes(key),cost=key==='PO',money=spec?.table==='price',data=LJ.docData(p,key,e),{entries,target,totalPrice}=data;
 const heading=previewSpec?(spec.letter||Docs.library(p.scope).letter||[c.phone,c.email].filter(Boolean).join(' · ')||'Perdagangan dan jasa'):Docs.heading(p,e,key);
 const title=(!previewSpec&&cost&&c.po?c.po:spec?.name||titles[key]||'Dokumen'),number=previewSpec?'':e.localNo||p.issued[key];

 const text=(x,y,v,sz=16,w=400,align='start',more={})=>h`<text${at({x,y,'font-size':sz,'font-weight':w,'text-anchor':align,...more})}>${v}</text>`;
 const line=(x,y,x2,y2,th=1)=>h`<path d="M${x} ${y} L${x2} ${y2}" fill="none" stroke="#1c2730" stroke-width="${th}"/>`;
 let rows=[];
 const addLines=(s,max=81,weight=400,sz=16)=>{for(const l of wrapWords(s,max))rows.push({h:22,draw:y=>text(78,y+16,l,sz,weight)})};
 const space=n=>rows.push({h:n,draw:()=>''});
 addLines((cost?'Kepada pemasok':joint?'Pihak kedua':'Kepada')+'  ·  '+target,73,700);
 if(e.address)addLines(e.address);if(joint)addLines('Penerima     '+(e.contact||'…………………………')+'   /   '+(e.position||'…………………………'));
 if(p.order&&!cost)addLines('Pesanan      '+p.order);
 if(joint&&p.issued.SJ)addLines('Surat Jalan  '+p.issued.SJ+'   ·   '+dateID(p.receivedAt));
 addLines('Pekerjaan    '+p.name);space(12);addLines(Docs.expand(e.body||'…………………………………………………………',p,e));
 for(const x of spec?.fields||[]){const v=e[x.id];if(v)addLines(x.name+'   '+(x.type==='date'?dateID(v):v))}
 const computed=Docs.calc(p,spec,data);if(computed)addLines((spec.formulaName||Docs.math.find(t=>t[0]===spec.formula)?.[1]||'Hasil')+'   '+computed,73,700);
 if(e.result)addLines('Hasil pemeriksaan   '+e.result);
 space(18);
 function tableRow(name,qty,price,value,i,header=false){
  const lines=wrapWords(name,money?31:59),height=Math.max(30,lines.length*18+12);
  rows.push({h:height,draw:y=>h`<rect x="78" y="${y}" width="638" height="${height}" fill="${header?'#edf0f3':'none'}" stroke="#414950"/>${[115, ...money?[357,450,576]:[572]].map(x=>line(x,y,x,y+height))}${text(96,y+20,i,14,header?700:400,'middle')}${lines.map((l,n)=>text(122,y+20+n*18,l,14,header?700:400))}${text(money?402:644,y+20,qty,14,header?700:400,'middle')}${money?h`${text(569,y+20,price,String(price).length>14?12:14,header?700:400,'end')}${text(708,y+20,value,String(value).length>15?12:14,header?700:400,'end')}`:''}`})
 }
 if(spec?.table!=='none'){
 tableRow('Nama barang / jasa','Jumlah','Harga satuan','Nilai (Rp)','No.',true);
 entries.forEach((t,i)=>tableRow(t.name,fmt(t.n)+' '+t.unit,fmt(t.price),fmt(lineValue(t)),i+1))
 }
 space(6);LJ.annotations(p,key,e,addLines,data);if(money&&totalPrice){space(8);rows.push({h:30,draw:y=>text(708,y+17,'Total     '+rp(totalPrice),17,700,'end')})}
 space(16);if(e.term&&key==='PNW')addLines('Masa berlaku penawaran   '+e.term);if(e.due&&['INV','NOTA'].includes(key))addLines('Jatuh tempo   '+dateID(e.due));
 if(e.notes)addLines('Catatan   '+e.notes);if(e.file)addLines('Lampiran terpisah   '+e.file);
 const signX=joint?232:565;rows.push({h:200,draw:y=>h`${text(565,y+36,(e.place||'………')+', '+(e.date?dateID(e.date):'………'),15,400,'middle')}${text(signX,y+64,joint?'Pihak pertama':'Hormat kami,',16,400,'middle')}${text(signX,y+86,c.name,15,700,'middle')}${text(signX,y+172,e.sign||'………………………',16,700,'middle')}${text(signX,y+192,e.post||c.post,15,400,'middle')}${joint?h`${text(565,y+64,'Pihak kedua',16,400,'middle')}${text(565,y+86,String(p.buyer).slice(0,38),15,700,'middle')}${text(565,y+172,e.contact||'………………………',16,700,'middle')}${text(565,y+192,e.position||'………………………',15,400,'middle')}`:''}`});
 const H=landscape?794:1123,W=landscape?1123:794,ox=(W-794)/2,header=!previewSpec||spec.header!==false;
 let copies=[[]],y=238;
 for(const r of rows){if(y+r.h>H-88){copies.push([]);y=238}copies.at(-1).push(r.draw(y));y+=r.h}
 return copies.map((parts,i)=>String(h`<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" role="img" aria-label="${title} · ${i+1}" font-family="Times New Roman,serif" fill="#141a21">
 <rect width="${W}" height="${H}" fill="white"/><g transform="translate(${ox} 0)">
 ${header?h`${c.logo?h`<image x="78" y="52" width="85" height="62" href="${c.logo.data}" preserveAspectRatio="xMidYMid meet"/>`:h`<g transform="translate(78 54)"><path fill="${p.scope==='ltj'?'#1b645d':'#3b526f'}" d="${p.scope==='ltj'?'M5 58L37 3H50L22 47H63L45 20L52 9L83 58Z':'M2 6H14L49 39V6H61V58H50L14 26V58H2Z'}"/></g>`}
 ${text(428,75,c.name.toUpperCase(),Math.min(27,893/c.name.length),700,'middle')}${text(428,100,c.office,Math.min(16,956/c.office.length),400,'middle')}${text(410,120,heading,Math.min(14,925/heading.length),400,'middle')}
 ${line(78,135,716,135,2)}${line(78,139,716,139,.8)}`:''}
 ${text(397,180,title.toUpperCase(),Math.min(20,1010/title.length),700,'middle',{'text-decoration':'underline'})}${text(397,205,number?'Nomor   '+number:'Nomor   —',16,400,'middle')}
 <g transform="rotate(-36 397 ${H/2})" fill="#283740" opacity=".075">${text(397,H/2+40,issued?'SALINAN':'DRAF',issued?122:172,700,'middle')}</g>
 ${parts}${line(78,H-63,716,H-63,.7)}${text(78,H-43,'DRAF · '+p.id,12,400)}${text(716,H-43,'Halaman '+(i+1)+' dari '+copies.length,12,400,'end')}
 </g></svg>`))
}
// PALAPA mod-documents.js fit(), adapted to the frozen local SVG pages.
function previewScale(stage,mode='page',landscape=false){
 if(!stage)return 0;
 const el=$('.stage-b',stage),pages=$$('.a4',stage);
 if(!el||!pages.length||!el.clientWidth||!el.clientHeight)return 0;
 const style=getComputedStyle(el),size=key=>parseFloat(style[key])||0;
 const w=el.clientWidth-size('paddingLeft')-size('paddingRight'),h=el.clientHeight-size('paddingTop')-size('paddingBottom');
 const W=landscape?1123:794,H=landscape?794:1123,wide=Math.min(1,w/W),whole=h/H;
 const z=Math.max(.1,typeof mode==='number'&&mode>0?mode:mode==='width'||whole<.28?wide:Math.min(wide,whole));
 const rx=(el.scrollLeft+el.clientWidth/2)/(el.scrollWidth||1),ry=el.scrollTop/(el.scrollHeight||1);
 const was=pages[0].dataset.scale;
 for(const sheet of pages){
  sheet.style.width=W*z+'px';sheet.style.height=H*z+'px';sheet.style.aspectRatio=W+' / '+H;
  sheet.classList.toggle('landscape',landscape);sheet.dataset.scale=z
 }
 if(was&&Math.abs(+was-z)>.0005){el.scrollTop=ry*el.scrollHeight;el.scrollLeft=rx*el.scrollWidth-el.clientWidth/2}
 const label=$('[data-v3-scale-value],.scale-label span',stage);
 if(label)label.textContent=Math.round(100*z)+'%';
 return z
}
function fitSheet(){
 const stage=$('#pages')?.closest('.stage');if(!stage||!inEditor())return;
 const z=previewScale(stage,zoom,drawing?.[pageIndex]?.includes('viewBox="0 0 1123 794"'));
 if(!z)return;
 $('[data-act=zoom-out]',stage).disabled=z<=.1;
 $('[data-act=zoom-in]',stage).disabled=z>=2
}
const inEditor=()=>editor&&path[0]==='proyek'&&path[2]==='dok'&&!!docKey;
let sheetObserver;

function drawSheet(){
 if(!inEditor()||!$('#pages')||!current)return;
 const live=finalDoc?version(current,docKey):editor;
 const pages=live?.serverId&&!editor.dirty?Bridge.pages(live.serverId,drawSheet):null;
 if(finalDoc&&!pages){$('#pages').innerHTML=String(Bridge.waitPDF(live?.serverId));return}
 drawing=pages||docPages(current,docKey,editor,false);
 pageIndex=Math.min(pageIndex,drawing.length-1);
 $('#pages').innerHTML=String(h`<div class="a4"><img class="native-paper" alt="${titles[docKey]}" src="${pages?drawing[pageIndex]:'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(drawing[pageIndex])}"></div>`);
 $('#page-bar').innerHTML=String(drawing.length===1?h`<span class="small num" data-pages>1 halaman</span>`:h`${IB('chev-left','Halaman sebelumnya','pg-prev',{small:true,disabled:!pageIndex})}<span class="small num" data-pages>${pageIndex+1}/${drawing.length}</span>${IB('chev-right','Halaman berikutnya','pg-next',{small:true,disabled:pageIndex>=drawing.length-1})}`);fitSheet()
}
function keepEditor(explicit=false){
 if(!editor||finalDoc||!current)return;
 if(explicit)return Bridge.saveDraft(current,docKey,editor);
 editor.dirty=true;current.drafts[docKey]={...editor};const s=$('.svd');if(s)s.textContent='Belum disimpan';return true
}
function refreshGaps(){
 const stale=!finalDoc&&Docs.change(current,docKey,editor).length;
 const gaps=missing(editor),gap=U.gapBar({steps:gaps,fid:docKey});$('.ins-g')?.remove();
 if(gaps.length)$('.ins-h')?.insertAdjacentHTML('afterend',String(gap));
 const count=$('.ins-n');if(count){count.classList.toggle('warn-t',!!gaps.length||!!stale);count.innerHTML=String(stale?'Tinjau perubahan':gaps.length?gaps.length+' belum terisi':h`${icon('check-circle','i-s ok')}Lengkap`)}
 if($('#gap-count'))$('#gap-count').innerHTML=String(gaps.length?B(gaps.length+' belum terisi','first-gap',null,'t',{small:true}):'');
 $$('.doc-h [data-act=final],.doc-h .review-source').forEach(b=>b.outerHTML=String(primaryButton()))
}
function reveal(key){
 if(key.startsWith('company-'))return isOwner?go('#pengaturan/perusahaan/'+scope):warn('Minta Owner melengkapi identitas perusahaan.');
 if(key==='goodPrice')return go(url(current,'data/barang'));
 if(key==='invoiceBank'){
  if(org().banks.some(x=>x.active))return interactions['inv-new']();
  const message='Tambahkan rekening bank perusahaan sebelum menerbitkan Invoice.';
  return isOwner?confirmAction('Rekening bank belum tersedia',message,'Buka perusahaan',()=>go('#pengaturan/perusahaan/'+scope)):warn('Minta Owner menambahkan rekening bank perusahaan di Pengaturan.');
 }
 if(key==='clientAddress')return interactions['master-client'](null,{id:current.clientId});
 if(key==='deliveryScope')return $('#delivery-scope input')?.focus();
 if(key==='teamFact'||key==='receiverFact')return interactions['ref-facts']();

 if(U.split.off||half==='lembar'){U.split.off=false;half='isi';repaint()}
 U.focusGap(docKey,key);refreshGaps();const el=$('#f-'+key);if(!el)return;const details=el.closest('details');if(details)details.open=true;el.focus();el.scrollIntoView({block:'center'})
}
function bindEditor(){
 const el=$('#native-fields');const contact=$('#f-contact');if(contact&&!finalDoc){contact.setAttribute('list','recipients');contact.insertAdjacentHTML('afterend',String(h`<datalist id="recipients">${[...new Set([current.receiver,current.pic].filter(Boolean))].map(x=>h`<option value="${x}"></option>`)}</datalist>`))}if(el)el.oninput=e=>{
  const n=e.target;
  if(!finalDoc&&n.closest('#delivery-scope')){
   editor.scope=$$('#delivery-scope [data-delivery]:checked').map(x=>Number(x.dataset.delivery));
   editor.showValues=!!$('#show-values')?.checked;keepEditor();refreshGaps();drawSheet();return
  }
  if(!n.dataset.field||finalDoc)return;editor[n.name]=n.value;if(n.name==='sign'){const signer=org().signers.find(x=>x.name===n.value);editor.signId=signer?.id||'';editor.post=signer?.post||'';}keepEditor();refreshGaps();drawSheet()
 };
 const s=$('.ins-s');
 if(s){
  const drag=v=>{U.split.width=Math.min(640,Math.max(320,Math.min(v,$('.doc-g').clientWidth-410)));$('.doc-g').style.setProperty('--isi',U.split.width+'px');s.setAttribute('aria-valuenow',U.split.width);fitSheet()};
  s.onpointerdown=e=>{if(e.button)return;e.preventDefault();s.setPointerCapture(e.pointerId);s.classList.add('on')};s.onpointermove=e=>{if(s.hasPointerCapture(e.pointerId))drag(e.clientX-$('.doc-g').getBoundingClientRect().left)};s.onlostpointercapture=()=>s.classList.remove('on');s.ondblclick=()=>drag(400);s.onkeydown=e=>{if(['ArrowLeft','ArrowRight'].includes(e.key)){e.preventDefault();drag(U.split.width+(e.key==='ArrowLeft'?-16:16))}}
 }
 drawSheet();refreshGaps();requestAnimationFrame(fitSheet);
 const box=$('#pages')?.closest('.stage-b');if(box){sheetObserver=new ResizeObserver(()=>fitSheet());sheetObserver.observe(box)}
}
on('detach',()=>{editor.file='';delete editor.attachment;keepEditor();repaint()});on('side',(b,d)=>{half=d.v;repaint()});on('isian-off',()=>{U.split.off=!U.split.off;repaint()});
on('go-gap',(b,d)=>{closeDialog(b.closest('dialog'),true);reveal(d.key)});
on('first-gap',()=>reveal(missing(editor)[0]?.key));on('isian-ke',(b,d)=>reveal(d.x));
on('pg-prev',()=>{pageIndex=Math.max(0,pageIndex-1);drawSheet()});on('pg-next',()=>{pageIndex++;drawSheet()});
const scales=[.25,.5,.75,1,1.25,1.5,2];
function zoomStep(dir){
 const z=Number($('#pages .a4')?.dataset.scale);if(!z)return;
 zoom=dir>0?scales.find(x=>x>z+.001)||2:scales.findLast(x=>x<z-.001)||.1;fitSheet()
}
on('zoom-in',()=>zoomStep(1));on('zoom-out',()=>zoomStep(-1));
openWith('zoom',b=>pop(b,menu([['page','Pas halaman','Satu halaman terlihat penuh'],['width','Pas lebar','Selebar ruang yang ada'],...scales.map(z=>[z,Math.round(z*100)+'%'])].map(([k,n,note])=>['setzoom',n,zoom===k?'check':'',k,note])),{align:'end'}));
on('setzoom',(b,d)=>{zoom=['page','width'].includes(d.id)?d.id:+d.id;fitSheet();$('.scale-label')?.focus({preventScroll:true})});
on('mode-doc',(b,d)=>{if(d.id==='edit'){modal('Edit teks',h`<div class="stack">${field('body','Isi dokumen',editor.body,{area:true,rows:6,limit:550,required:true})}${field('notes','Catatan',editor.notes,{area:true,limit:300,optional:true})}</div>`,h`${closeBtn()}${send('Terapkan')}`,(v,dlg)=>{Object.assign(editor,v);keepEditor();closeDialog(dlg,true);repaint()},{guard:true})}else{half='lembar';drawSheet()}});
openWith('edit-menu',b=>pop(b,menu([!finalDoc&&['save-draft','Simpan draf','save'],['doc-history','Riwayat versi','history',docKey],['panel','Panel kerja','panel-right'],[url(current,'data'),'Buka data proyek','external'],!!current.drafts[docKey]&&['delete-draft','Hapus draf','trash',docKey,'','',true]]),{align:'end'}));
on('save-draft',()=>keepEditor(true));
on('pdf',()=>Bridge.downloadDocument(current,docKey,editor,finalDoc));

// Status pekerjaan follows the active workspace. An edition always reads its own frozen copy.
let archiveScope='',archiveTerm='',archiveView='work';
function archiveRows(){
 const current=archiveView==='work';
 const issued=()=>Docs.entries(scope,false,false,true).filter(x=>(buy||Docs.spec(x.k,scope)?.category!=='cost')&&(archiveView==='old'?x.old&&!x.voided:archiveView==='void'?x.voided:!x.voided&&!x.old)).map(x=>({
  p:x.p,name:x.title,key:x.k,number:x.number,version:x.rev,index:x.index,date:x.date,
  sub:'Versi '+x.rev+(x.version?.signed?' · Bertanda tangan':''),label:x.voided?'Batal':x.old?'Diganti':'Terbit',tone:x.voided?'bad':x.old?'netral':'ok',
  href:x.version?.serverId?'/documents/'+x.version.serverId:url(x.p,'dok/'+x.k),view:x.version?.serverId?'edition-open':''
 }));
 const incoming=()=>projects().flatMap(p=>{
  const files=(p.files||[]).filter(x=>x.key!=='PO'||buy);
  const all=[...files,...Object.entries(p.proofs).filter(([,f])=>!files.some(x=>x.id===f.id)).map(([key,f])=>({...f,key}))];
  if(p.order&&!all.some(x=>x.no===p.order))all.push({no:p.order,key:'ORDER',from:p.buyer,date:p.orderRecordedAt||p.createdAt});
  return all.filter(x=>x.key!=='PO'||buy).map((x,i)=>{
   const replaced=!!x.replacedBy||x.key&&x.key!=='TAX'&&p.proofs[x.key]?.id&&x.id!==p.proofs[x.key].id;
   return {p,name:x.kind||titles[x.key]||x.name,key:x.key,number:x.no,date:x.date||x.recorded,sub:x.from||p.buyer,
    label:replaced?'Diganti':'Diterima',tone:replaced?'netral':'info',file:x.id,view:x.data?'edition-incoming':'',href:url(p,'berkas')}
  })
 });
 const tasks=()=>projects().flatMap(p=>plan(p).items.filter(t=>(t.stage!=='cost'||buy)&&(!t.locked||t.final)).map(t=>({...t,p,date:t.draft?.date||version(p,t.key)?.date||p.proofs[t.key]?.date||p.date,sub:t.why})));
 const list=(current?tasks():archiveView==='inbox'?incoming():issued()).filter(x=>Ranges.within('editions',x.date)&&norm([x.p.name,x.p.id,x.p.buyer,x.key,x.name,x.sub,x.number].join(' ')).includes(norm(archiveTerm))).sort((a,b)=>(b.date||'').localeCompare(a.date||''));
 const open=x=>x.view?B('Buka',x.view,null,'t',{small:true,aria:'Buka '+x.name+' '+x.sub,data:{id:x.p.id,k:x.key,version:x.index,file:x.file}}):B('Buka',x.href,null,'t',{small:true,aria:'Buka '+x.name});
 const head=x=>h`<span>${x.name}</span>${x.key?h` <span class="doc-code num">${x.key}</span>`:''}`;
 return tbl(list,[col('Dokumen',head,{head:true,sub:x=>h`<span class="edition-meta">${[x.number,x.sub].filter(Boolean).join(' · ')}</span>`}),
  col('Proyek',x=>h`<a class="edition-project" href="${url(x.p)}">${x.p.name}</a>`),
  col('Tanggal',x=>dateID(x.date)),col('Status',x=>st(x.label,x.tone),{stat:true}),col('',open,{acts:true,w:'90px'})],
  {caption:'Arsip dokumen',empty:empty('Dokumen tidak ditemukan','Ubah kata pencarian, periode atau edisi.',B('Hapus pencarian dan filter','archive-clear'),'search')})
}
function projectArchive(){
 if(archiveScope!==scope){archiveScope=scope;archiveTerm='';archiveView='work';Ranges.set('editions','semua')}
 const states=[['work','Status pekerjaan'],['current','Edisi terbit'],['old','Edisi lama'],['void','Dibatalkan'],['inbox','Berkas masuk']];
 return bodyCard(h`<div id="all-docs">${archiveRows()}</div>`,bar(h`${find('Cari dokumen','all-search',archiveTerm)}${pick('edition-filter','Tampilan arsip',states,archiveView)}${Ranges.widget('editions')}`))
}
on('archive-clear',()=>{archiveTerm='';archiveView='work';Ranges.set('editions','semua');repaint()});
on('edition-open',(_,{id,k,version:index})=>{
 const p=findProject(id);if(!p||!buy&&(k==='PO'||Docs.spec(k,scope)?.category==='cost'))return;
 const v=p.versions[k]?.[+index];if(!v?.serverId)return;
 LJ.viewer(v,'Versi '+(+index+1)+' · '+(Docs.spec(k,scope,v.fields?.templateVersion)?.name||k))
});
on('edition-incoming',(_,{id,file})=>{
 const p=findProject(id),x=p?.files?.find(t=>t.id===file);if(x?.data&&(x.key!=='PO'||buy))Tools.showFile(x)
});
function globalPage(section){
 const list=projects();let name=navigation().find(i=>i.key===section)?.label,content;
 if(!name)return denied();
 if(section==='tugas')content=bodyCard(tasks().length?U.workRows(tasks()):empty('Tidak ada tugas','Semua langkah sudah ditangani.',B('Daftar proyek','#proyek')));
 if(section==='dokumen')content=projectArchive();
 return content?page(name,h`${head(name)}${content}`,section):denied()
}
function build(){
 current=null;editor=null;historyKey='';docKey='';
 if(path[0]==='beranda')return dashboard();
 if(path[0]==='baru')return creation();
 if(path[0]!=='proyek')return globalPage(path[0]);
 if(!path[1]||Object.hasOwn(scopes,path[1]))return projectList();
 const p=findProject(path[1]);if(!p||p.standalone&&(path[2]!=='dok'||path[3]!=='PO'))return denied();
 if(path[3]==='PO'&&registry.document?.type==='PO'&&registry.document.project_id===p.serverId)p.purchase=String(registry.document.source_id);
 setContext(p);
 if(path[2]==='dok')return AppData.editorPage?.(p)||docPage(p);
 if(section==='docs')return AppData.documentsPage?.(p)||documents(p);
 if(section==='berkas')return work(p,'berkas',Tools.body(LJ.archive(p),AppData.incomingList(p)));
 if(section==='data')return AppData.dataPage(p);
 if(section==='kirim')return AppData.deliveryPage(p);
 if(section==='tagihan')return AppData.billingPage(p);
 if(section==='biaya')return AppData.costPage(p);
 if(section==='riwayat')return work(p,section,card('Riwayat proyek',infoTrail(p.events.filter(readableEvent).map(e=>displayEvent(e))),{flush:true}));
 return denied()
}
function bind(){
 sheetObserver?.disconnect();
 if($('#project-search')){if(focusNew){focusNew=false;requestAnimationFrame(()=>$('a[href="#baru"]')?.focus())}$('#project-search').oninput=e=>{q=e.target.value;$('#records').innerHTML=String(rows())}}
 if($('#all-search')){
  const redraw=()=>{const el=$('#all-docs');el.innerHTML=String(archiveRows());Languages.apply(el)};
  $('#all-search').oninput=e=>{archiveTerm=e.target.value;redraw()};
  $('#edition-filter').onchange=e=>{archiveView=e.target.value;redraw()}
 }
 if($('#doc-q')){$('#doc-q').oninput=e=>{docTerm=e.target.value;$('#doc-list').innerHTML=String(docGroup(current))};$('#doc-filter').onchange=e=>{docFilter=e.target.value;$('#doc-list').innerHTML=String(docGroup(current))}}
 if($('#setup')){if($('#setup [name=buyer]'))LJ.bindClient($('#setup'));const title=$('.stp-h h2');if(title){title.id='project-step-title';title.tabIndex=-1;requestAnimationFrame(()=>title.focus({preventScroll:true}))}$('#setup').oninput=readSetup;$('#setup').onsubmit=e=>{e.preventDefault();toStep(correcting?2:stepN+1)}}
 if($('#item-grid'))bindGrid(gridTarget());
 if($('#edit-goods'))$('#edit-goods').onsubmit=saveGrid;
 if(path[3]==='barang')$('#goods')?.scrollIntoView({block:'nearest'});
 if(inEditor()){$('.main').style.setProperty('--context-h',$('.top').offsetHeight+'px');bindEditor()}
}
controller={home:'beranda',guard,projects,navigation,prefs,company:companyHeader,counts:()=>({tugas:LJ.queue?.().length??tasks().length,tagihan:activeBills().length+(LJ.openings?.().filter(x=>x.status==='final'&&LJ.balance(x)>0).length||0)}),page:build,bind,hidePanel,panel:displayPanel,
 notifications:()=>tasks().slice(0,3).map(({at,...t})=>({...t,id:scope+t.href+t.text})),
 search(mode){const rows=projects().map(p=>({group:'Proyek',icon:'folder',label:p.name,sub:p.buyer,terms:p.id,href:resumeUrl(p)}));
 if(mode==='projects')return rows;
 return [...rows,...manage?[{group:'Tindakan',label:'Buat proyek',icon:'plus',href:'#baru'}]:[],...projects().flatMap(p=>plan(p).items.map(x=>({group:'Dokumen',label:x.name,sub:p.name,terms:p.id+' '+x.code+' '+x.why,href:x.href})))]},
 key(e,k,mod){if(mod&&k==='s'&&$('#edit-goods')&&!topDlg()){e.preventDefault();$('#edit-goods').requestSubmit();return}if(k==='escape'&&docPick&&$('#batch-bar')&&!topDlg()){interactions['pick-end']();return}if(mod&&k==='s'&&inEditor()&&!topDlg()){e.preventDefault();keepEditor(true)}},resize(){if(panel)displayPanel(panel);if(inEditor()){$('.main').style.setProperty('--context-h',$('.top').offsetHeight+'px');fitSheet()}}};

AppData.scope=()=>scope;
AppData.project={goodsCard,previewScale,clearPick,revealAdded,resumeUrl,org,companies,canScope,scopeList,projects,findProject,url,work,record,recentEvents,make,persist,plan,figures,invoice,total,portion,
 missing,reveal,keepEditor,identity,template,fieldsFor,docPages,activeDoc,get final(){return finalDoc},titles,done,version,buy,clientNames:clients,switchScope,activeBills,tasks,documents,docPage,goodsTable,editItem,projectList,phase,groups:groupNames,
 startClient(name){setup=make({scope,channel:'Reguler',name:'',buyer:name});stepN=0;go('baru')},get setup(){return setup},get current(){return current},get editor(){return editor},get section(){return section},
 get code(){return docKey},get source(){return all.filter(x=>canScope(x.scope))},get company(){return scope},
 add(x){all.unshift(x);if(!persist()){all.shift();return false}return true}
};
})();
