'use strict';
(()=>{
 const {J,W,all,invoiceLink}=LJ,{button,body}=Tools;
 const permission=boot.state.reports,can=k=>permission.kinds.includes(k);
 const see=can('sales'),profit=can('project-profit');
 const api={piutang:'receivables',penjualan:'sales',laba:'project-profit',stok:'stock-value',home:'sales'};
 const keys=[['piutang','Piutang'],['penjualan','Penjualan & uang masuk'],['laba','Laba proyek'],['stok','Nilai stok']].filter(([key])=>can(api[key]));
 const today=permission.today,query=new URLSearchParams(location.search),deep=location.pathname.startsWith('/reports/');
 const active=deep?boot.props.filters||{}:{};
 let range='bulan-ini',from='',to=today,asOf=active.tanggal||today,buyer=String(active.client||''),group=active.kelompok==='klien'?'buyer':'month';
 let filter=({selesai:'done',berjalan:'active',penawaran:'quote',batal:'cancel'})[active.status]||'';
 let company=deep&&query.get('company')==='all'?'all':'current',last=null;
 let focusProject=deep?query.get('project')||'':'',focusPart='performance';
 if(deep&&active.dari&&active.sampai)Ranges.set('business',active.periode==='semua'?'semua':active.dari+'..'+active.sampai);
 const showAll=()=>company==='all'&&J.scopeList().length>1;
 const subjects=()=>showAll()?J.source:J.projects();
 const targetList=()=>subjects().filter(p=>{
  const val=Results.allocation(p);
  return val&&(!filter||({active:['active'],quote:['quotation'],done:['completed','completed_with_note'],cancel:['cancelled']})[filter]?.includes(val.state))&&Ranges.within('business',Results.cohort(p),'bulan-ini')
 });
 const localScope=()=>showAll()?'all':String(J.company);
 let projected=null,remote=null,requestState=null;
 const numbers=()=>subjects().flatMap(p=>{
  const row=projected?.projects?.[p.serverId];
  return row&&row.number===p.id?[{...row,p}]:[]
 });
 function loadReport(key){
  const params=new URLSearchParams({company:localScope()});
  if(key==='home'||key==='laba'||key==='penjualan'){
   params.set('periode',range==='semua'?'semua':'kustom');
   if(range!=='semua'){params.set('dari',from);params.set('sampai',to)}
   if(key==='home')params.set('view','home');
   if(key==='home'||key==='laba'){
    if(focusProject&&!targetList().some(p=>String(p.serverId)===focusProject))focusProject='';
    if(focusProject)params.set('project',focusProject);
    if(filter)params.set('status',({done:'selesai',active:'berjalan',quote:'penawaran',cancel:'batal'})[filter])
   }else params.set('kelompok',group==='month'?'bulan':'klien')
  }else if(key==='piutang'){
   params.set('tanggal',asOf);
   if(buyer)params.set('client',buyer)
  }
  const url='/reports/'+api[key]+'?'+params;
  if(requestState?.url===url&&requestState.route===route){
   if(requestState.reply){
    remote=requestState.reply;projected=key==='home'?remote.profit:remote;last=remote.export;
    return null
   }
  }else{
   last=projected=remote=null;
   const state=requestState={url,route};
   Bridge.request('GET',url).then(value=>{state.reply=value}).catch(e=>{
    state.error=e.message==='Failed to fetch'?'Periksa koneksi, lalu coba kembali.':e.message
   }).finally(()=>{
    if(requestState!==state||route!==state.route)return;
    const resume=()=>{
     if(requestState!==state||route!==state.route)return;
     const opened=topDlg();
     if(opened){opened.addEventListener('close',()=>requestAnimationFrame(resume),{once:true});return}
     const menu=dropdown?.el;
     if(menu?.isConnected){
      const observer=new MutationObserver(()=>{
       if(menu.isConnected&&requestState===state&&route===state.route)return;
       observer.disconnect();requestAnimationFrame(resume)
      });
      observer.observe(menu.parentNode,{childList:true});
      return
     }
     repaint()
    };
    resume()
   })
  }
  const error=requestState.error,title=key==='home'?'Beranda':'Laporan';
  const progress=error?empty('Laporan belum dapat dimuat',error,body(B('Coba lagi','rpt-retry','refresh'),B('Atur ulang filter','rpt-reset'))):h`<div role="status" aria-live="polite" class="muted">Memuat laporan…</div>`;
  const header=key==='home'?'':head(title,{tabs:tabs(keys.map(([id,n])=>[id,n,null,'#laporan/'+id]),key,title)});
  return page(title,h`${header}${bodyCard(progress)}`,key==='home'?'beranda':'laporan')
 }
 on('rpt-retry',()=>{requestState=null;repaint()});
 on('rpt-reset',()=>{AppData.resetFocus();Ranges.set('business','bulan-ini');requestState=null;repaint()});
 const cashCards=(r,href=true)=>{
  const link=href?'#laporan/laba':'',active=r.missing?null:r.net;
  const parts=[['Pendapatan tanpa PPN',amount(r.revenue)],['Biaya proyek',r.missing?'HPP belum lengkap':amount(r.cost)],['Laba bersih',active==null?'Belum lengkap':amount(r.net)],['Margin',active==null?'–':Results.pct(r.margin)]];
  return h`<div class="tiles">${parts.map(([label,value])=>U.stat({label,value,href:link||undefined}))}</div>`
 };
 const breakdown=(r,authorized=true)=>[
  ['Pendapatan tanpa PPN',amount(r.revenue)],...(J.buy?[['Pembelian langsung',amount(r.direct)],['Alokasi stok',amount(r.stock)],['Laba kotor',r.missing?'HPP belum lengkap':amount(r.gross)],['Biaya lain',amount(r.other)],['Biaya pembayaran',amount(r.fee)]]:[]),['Penghapusan piutang',amount(r.write)],['Total biaya proyek',amount(r.cost)],['Laba bersih',r.missing?'–':amount(r.net)],['Margin',r.missing?'–':Results.pct(r.margin)],['Nilai invoice',amount(r.billed)],['Uang masuk',amount(r.paid)],['Piutang',amount(r.left)],['Pembayaran',r.status]];
 AppData.projectResults=p=>{
  const c=Results.allocation(p);if(!c)return '';
  const r=Results.of(p);
  return card(r?'Laba proyek':'Alokasi biaya',facts(r?breakdown(r):[['Pembelian langsung',amount(c.direct)],['Alokasi stok',amount(c.stock)],['Biaya lain',amount(c.other)],['Biaya pembayaran',amount(c.fee)]]),{acts:r?button('Laporan','profit-only',p.id,'chart'):'',foot:'Pembelian ke stok masuk biaya saat barang dikeluarkan.'})
 };
 on('profit-only',(_,{id})=>{if(!profit||!J.findProject(id))return;focusProject=String(J.findProject(id).serverId);company='current';filter='';Ranges.set('business','semua');go('#laporan/laba')});
 on('project-amounts',(_,{id})=>{
  if(!profit)return;const c=numbers().find(r=>String(r.p.serverId)===id);if(!c)return;
  const p=c.p;modal('Laba proyek',body(h`<div><b>${p.name}</b><p class="small muted">${J.companies[p.scope].name} · ${dateID(Results.cohort(p))}</p></div>`,facts(breakdown(c))),h`${closeBtn('Tutup')}${button('Buka proyek','result-project',p.serverId,'folder','p')}`)
 });
 on('result-project',(_,{id})=>{const p=J.source.find(x=>String(x.serverId)===id);if(!p||!profit)return;closeDialog();J.switchScope(p.scope,'proyek/'+p.id)});
 const profitHead=()=>{
  const all=numbers(),n=projected.totals,choices=[['','Semua proyek'],...targetList().map(p=>[String(p.serverId),p.name])];
  return card('Laba proyek',body(period(),orgFilter(),pick('profit-one','Proyek',choices,focusProject),all.length?facts([['Pendapatan tanpa PPN',amount(n.revenue)],['Biaya proyek',amount(n.cost)],['Laba kotor',n.missing?'HPP belum lengkap':amount(n.gross)],['Laba bersih',n.missing?'–':amount(n.net)],['Margin',n.missing?'–':Results.pct(n.margin)]]):empty('Tidak ada proyek pada periode ini','Ubah rentang tanggal.')),{acts:B('Laporan','#laporan/laba',null,'t',{small:true}),foot:all.length+' proyek · Nilai sepanjang umur proyek'})
 };
 function profitView(header){
  if(!profit)return denied();
  const items=numbers(),t=projected.totals;
  const fields={
   performance:[['Pendapatan','revenue'],['Biaya','cost'],['Laba kotor','gross'],['Laba bersih','net'],['Margin','margin']],
   allocation:[['Beli langsung','direct'],['Dari stok','stock'],['Biaya lain','other'],['Biaya bayar','fee'],['Penghapusan','write']],
   payment:[['Invoice','billed'],['Uang masuk','paid'],['Piutang','left'],['Status','status']]
  }[focusPart];
  const dims=reportBar(h`${period()}${orgFilter()}${pick('profit-one','Pilih proyek',[['','Semua proyek'],...targetList().map(p=>[String(p.serverId),p.name])],focusProject)}${pick('report-status','Status proyek',[['','Semua status'],['quote','Penawaran'],['active','Berjalan'],['done','Selesai'],['cancel','Batal']],filter)}`);
  const cols=[col('Proyek',r=>r.p.name,{head:true,sub:r=>h`${J.companies[r.p.scope].code} · ${dateID(Results.cohort(r.p))}<span class="rpt-mobile">${focusPart==='performance'?(r.missing?'HPP belum lengkap':'Biaya '+rp(r.cost)+' · Margin '+Results.pct(r.margin)):focusPart==='allocation'?'Biaya '+rp(r.cost):r.status}</span>`}),
   ...fields.map(([title,k],i)=>col(title,x=>k==='status'?st(x.status,x.status==='Lunas'?'ok':'netral'):x.missing&&['net','gross','margin','cost'].includes(k)?'–':k==='margin'?Results.pct(x[k]):amount(x[k]),{r:k!=='status',p:i===fields.length-2?1:2})),
   col('',x=>IB('eye','Rincian '+x.p.name,'project-amounts',{small:true,data:{id:x.p.serverId}}),{acts:true,w:'44px'})];
  const rows=tbl(items,cols,{cls:'rpt-data',caption:'Laba proyek',empty:empty('Tidak ada proyek pada periode ini','Ubah periode, perusahaan atau status proyek.')});
  last=projected.export;
  const actions=segment([['performance','Laba'],...(J.buy?[['allocation','Biaya']]:[]),['payment','Pembayaran']],focusPart,'profit-part');
  return page('Laporan',h`${header}${body(bodyCard(body(dims,items.length?cashCards(t,false):'')),card('Laba proyek',rows,{flush:true,acts:actions,foot:'Periode mengikuti tanggal pesanan dicatat atau proyek dibuat. Angka mencakup seluruh umur proyek. Margin dihitung dari laba bersih dibagi pendapatan tanpa PPN.'}))}`,'laporan')
 }
 on('profit-part',(_,{id})=>{focusPart=id;repaint()});
 AppData.steps.push(()=>{const el=$('#profit-one');if(el)el.onchange=()=>{focusProject=el.value;repaint()}});
 AppData.resetFocus=()=>{focusProject='';company='current';filter='';buyer='';asOf=today;group='month';requestState=null};

 function applyPeriod(p){
  range=p.key;from=p.from||'2000-01-01';to=p.to&&p.to<today?p.to:today
 }
 const orgFilter=()=>{
  if(J.scopeList().length<2)return '';
  const name=showAll()?'Semua perusahaan':J.org().name;
  return U.btn(name,{id:'org-report',icon:'building',end:'chev-down',aria:'Cakupan perusahaan, '+name,title:name,pop:'report-scope',cls:'v3-company-selector'})
 };
 openWith('report-scope',b=>{
  const rows=[...J.scopeList(),['all','Semua perusahaan']];
  pop(b,h`<div class="menu" role="group" aria-label="Cakupan perusahaan">${rows.map(([id,name])=>h`<button type="button" data-act="report-scope-set" data-id="${id}"${at({'aria-current':id===localScope()?'true':null})}>${icon('building')}<span class="grow"><b>${name}</b>${J.companies[id]?h`<small>${J.companies[id].code}</small>`:''}</span>${id===localScope()?icon('check','i-s'):''}</button>`)}</div>`,{cls:'company-choices keep',title:'Cakupan perusahaan',width:296})
 });
 on('report-scope-set',(_,{id})=>{
  if(id!=='all'&&!J.canScope(id))return;
  if(id!=='all'&&String(id)!==String(J.company))return J.switchScope(id,path.join('/'));
  company=id==='all'?'all':'current';buyer=focusProject='';repaint()
 });
 const period=()=>Ranges.widget('business','bulan-ini',p=>{focusProject='';asOf=p.to&&p.to<today?p.to:today;applyPeriod(p)});
 const legend=(n)=>new Intl.NumberFormat('id-ID',{notation:'compact',maximumFractionDigits:1}).format(n);
 const chart=(series,values)=>{
  if(series.length<2)return h`<ul class="rws">${[['Ditagih',values[1]],['Uang masuk',values[2]]].map(([name,v])=>h`<li><a class="rw" href="#laporan/penjualan"><span class="grow">${name}</span>${amount(v)}</a></li>`)}</ul>`;
  const data=[],visible=range==='semua'?series.slice(Math.max(0,series.findIndex(t=>t.invoiced||t.collected))):series;
  const step=Math.max(1,Math.ceil(visible.length/6));
  for(let i=0;i<visible.length;i+=step){
   const rows=visible.slice(i,i+step),a=rows[0].from,b=rows.at(-1).to;
   const label=Ranges.days(from,to)<92?String(+a.slice(-2)):new Date(a+'T12:00:00Z').toLocaleDateString('id-ID',{month:'short',...(Ranges.days(from,to)>366?{year:'2-digit'}:{})});
   data.push({label,full:dateID(a)+(a===b?'':' – '+dateID(b)),v:[sum(rows,t=>t.invoiced),sum(rows,t=>t.collected)]})
  }
  return U.columns({series:['Ditagih','Uang masuk'],data,fmt:rp,cap:legend,height:150})
 };
 const queue=()=>{
  const a=J.tasks().slice();
  for(const t of LJ.buys().filter(t=>['ordered','partial'].includes(t.status)))a.push({title:'Terima barang',sub:t.supplier,icon:'package',href:'#pembelian/'+t.id,text:'Menunggu',tone:'warn'});
  for(const x of W.ledger().counts.filter(x=>x.state==='draft'))a.push({title:'Tinjau penghitungan',sub:x.id,icon:'clipboard-check',href:'#stok/hitung/'+x.id,text:'Draf',tone:'warn'});
  return a
 };
 const eligible=()=>J.scopeList().some(([id])=>J.companies[id].active!==false);
 const createProject=(primary=false)=>{
  if(eligible())return B('Buat proyek','#baru','plus',primary?'p':'',{small:primary});
  return h`<button type="button" aria-describedby="why-disabled" class="btn" disabled>${icon('plus')}<span>Buat proyek</span></button>`
 };
 const recent=projects=>card('Proyek berjalan',projects.length?U.workRows(projects.slice(0,5).map(p=>({title:p.name,sub:p.buyer,href:J.resumeUrl(p),icon:'folder',text:J.phase(p),at:dateID(p.date)}))):empty('Belum ada proyek',null,createProject()),{flush:true,acts:B('Daftar proyek','#proyek',null,'t',{small:true})});
 const work=()=>{const rows=queue();return card(isOwner?'Perlu dikerjakan':'Pekerjaan',rows.length?U.workRows(rows.slice(0,5)):empty('Tidak ada tugas'),{flush:true,acts:h`${B('Tugas saya','#tugas',null,'t',{small:true})}${createProject(true)}`})};

 function home(){
  applyPeriod(Ranges.get('business','bulan-ini'));
  if(see&&J.company){const waiting=loadReport('home');if(waiting)return waiting}
  const projects=J.projects().filter(x=>!x.closed),top=eligible()?'':h`<p role="status" class="muted" id="why-disabled">Minta Owner mengaktifkan perusahaan Anda sebelum membuat proyek.</p>`;
  if(!J.company)return page('Beranda',empty('Belum ada perusahaan',isOwner?'Atur identitas perusahaan untuk memulai.':'Hubungi Owner untuk memperoleh akses.',isOwner?B('Perusahaan','#pengaturan/perusahaan','building','p'):null),'beranda');

  if(!isOwner){
   const counts=J.activeBills().length,stats=[['Proyek berjalan',projects.length,'#proyek'],['Tugas saya',queue().length,'#tugas'],['Tagihan terbuka',counts,'#tagihan'],see?['Sisa piutang',amount(remote.remaining),'#laporan/piutang']:['Perlu dikirim',projects.filter(p=>p.order&&!p.delivery).length,'#proyek/kirim']].map(([label,value,href])=>U.stat({label,value,href}));
   const attention=card('Kesiapan dokumen',projects.length?h`<ul class="rws">${projects.slice(0,5).map(p=>{const {count:c}=J.plan(p);return h`<li><a class="rw" href="${J.url(p)}">${U.meter(c.done,c.total)}<span class="grow"><b class="clip">${p.name}</b><small>${c.done} dari ${c.total} selesai</small></span></a></li>`})}</ul>`:empty('Belum ada proyek'),{flush:true});
   const activity=card('Aktivitas terakhir',infoTrail(J.recentEvents(projects)),{flush:true});
   return page('Beranda',body(top,U.adminHome(stats,work(),attention,recent(projects),activity)),'beranda')
  }
  const {values,previous:other,late}=remote;
  const stats=[['Proyek berjalan','#proyek'],['Nilai ditagih','#laporan/penjualan'],['Uang masuk','#laporan/penjualan'],['Piutang','#laporan/piutang']].map(([label,href],i)=>U.stat({label,value:i?amount(values[i]):values[i],note:range==='semua'?'':(other[i]?(i?rp(other[i]):fmt(other[i]))+' sebelumnya':'Sebelumnya '+(i?'Rp0':'0'))+(i===3&&late?' · '+late+' lewat tempo':''),href}));
  const issues=[];
  const attention=(name,n,href,icon,detail)=>{if(n)issues.push({title:name,text:String(n),tone:'warn',sub:detail||J.org().name,href,icon})};
  attention('Piutang lewat tempo',late,'#laporan/piutang','receipt',rp(remote.overdue));
  attention('Belum ditagihkan',remote.unbilled,'#tagihan','receipt');
  attention('Pengiriman menunggu stok',projects.filter(p=>p.order&&LJ.remaining(p).some(t=>t.tracked&&t.q>1000*(W.product(t.itemId)?.stock||0))).length,'#stok','truck');
  attention('Hitung stok terbuka',W.ledger().counts.filter(t=>t.state==='draft').length,'#stok/hitung','clipboard-check');
  attention('HPP belum lengkap',W.stock().filter(t=>t.stock>0&&!W.valueOf(t)).length,'#laporan/stok','boxes');
  attention('Rekening belum diatur',!LJ.bank(J.org())?1:0,'#pengaturan/perusahaan/'+J.company,'landmark');
  const pending=card('Perlu perhatian',issues.length?U.workRows(issues):empty('Semua sudah ditangani'),{flush:true});
  const trend=card('Ditagih & uang masuk',chart(remote.series,values),{cls:'c-chart',acts:B('Laporan','#laporan/penjualan',null,'t',{small:true})});
  const audit=AppData.audit().filter(x=>!x.scope||showAll()||x.scope===J.company);
  const byProject=new Set(audit.filter(x=>x.area==='Proyek').map(x=>x.projectId||x.detail));
  const events=card('Aktivitas terakhir',infoTrail([...audit.map(x=>[x.action,x.area+' · '+dateID(x.date)+(x.time?' · '+x.time+' WIB':''),x.actorName||x.by||'Pelaku tidak tercatat']),...J.recentEvents(projects.filter(p=>!byProject.has(p.id)))].slice(0,4)),{flush:true,acts:B('Riwayat','#pengaturan/audit',null,'t',{small:true})});
  return page('Beranda',body(top,U.adminHome(stats,work(),profitHead(),trend,pending),U.rows({k:'75',of:[recent(projects),events]})),'beranda')
 }
 LJ.queue=queue;AppData.register('beranda',home);
 let taskCompany='',taskQuery='',taskGroup='';
 const taskGroups=()=>[['','Semua tugas'],['proyek','Proyek'],...J.buy?[['pembelian','Pembelian']]:[],['stok','Stok']];
 function taskRows(){
  const rows=queue().filter(x=>(!taskGroup||x.href.startsWith('#'+taskGroup+'/'))&&norm([x.title,x.sub,x.text,x.href].join(' ')).includes(norm(taskQuery)));
  if(rows.length)return U.workRows(rows);
  return taskQuery||taskGroup?empty('Tugas tidak ditemukan','Ubah kata pencarian atau pilih kelompok lain.',B('Hapus pencarian dan filter','task-clear'),'search'):empty('Tidak ada pekerjaan','Semua tugas sudah ditangani.',B('Daftar proyek','#proyek'))
 }
 AppData.register('tugas',()=>{
  if(taskCompany!==J.company){taskCompany=J.company;taskQuery=taskGroup=''}
  const tools=bar(h`${find('Cari tugas','task-search',taskQuery)}${pick('task-filter','Kelompok tugas',taskGroups(),taskGroup)}`);
  return page('Tugas saya',h`${head('Tugas saya')}${bodyCard(h`<div id="task-list">${taskRows()}</div>`,tools)}`,'tugas')
 });
 on('task-clear',()=>{taskQuery=taskGroup='';repaint();$('#task-search')?.focus()});
 AppData.steps.push(()=>{
  if(!$('#task-search'))return;
  const draw=()=>{const panel=$('#task-list');panel.innerHTML=String(taskRows());Languages.apply(panel)};
  $('#task-search').oninput=e=>{taskQuery=e.target.value;draw()};
  $('#task-filter').onchange=e=>{taskGroup=e.target.value;draw()}
 });

 const reportBar=x=>h`<div class="bar rpt-filters">${x}</div>`;
 let debtRows=[],reportRows=[];
 const ageLabel=t=>{
  if(!t.due)return 'Tanpa tanggal jatuh tempo';
  const days=Math.floor((Date.parse(asOf)-Date.parse(t.due))/86400000);
  return days>0?'Terlambat '+days+' hari':days===0?'Jatuh tempo hari ini':'Belum jatuh tempo'
 };
 on('rpt-age',(_,{id})=>{
  const item=debtRows[id];if(!see||path[0]!=='laporan'||(path[1]&&path[1]!=='piutang')||!item||!J.canScope(item.scope))return;
  modal('Umur piutang',body(facts([['Klien',item.row[0]],['Perusahaan',J.companies[item.scope].name],['Posisi',dateID(asOf)],['Sisa',amount(item.row.at(-1))]]),
   tbl(item.lines,[col('Tagihan',t=>t.id,{head:true,sub:t=>h`${t.due?'Jatuh tempo '+dateID(t.due)+' · ':''}${ageLabel(t)}`}),col('Sisa',t=>amount(t.left),{r:true}),
    col('',t=>IB('eye','Buka '+t.id,'rpt-invoice',{small:true,data:{id,index:item.lines.indexOf(t)}}),{acts:true,w:'52px'})],{caption:'Tagihan pada tanggal laporan',cls:'rpt-data'})),closeBtn('Tutup'))
 });
 on('rpt-invoice',(_,{id,index})=>{
  const t=debtRows[id]?.lines[index];if(!see||path[0]!=='laporan'||!t||!J.canScope(t.scope))return;
  closeDialog();
  if(/^\/projects\/\d+\/billing$/.test(t.href))return location.assign(t.href);
  const match=t.href.match(/^\/opening-receivables\/(\d+)$/);
  if(match)return J.switchScope(t.scope,'tagihan/awal/'+match[1]);
  if(/^\/(projects|opening-receivables)\//.test(t.href))location.assign(t.href)
 });
 on('rpt-stock',(_,{id})=>{
  const t=reportRows[id];if(path[1]!=='stok'||!see||!J.buy||!t||!J.canScope(t.scope))return;
  if(t.href)J.switchScope(t.scope,t.href.replace(/^#/,''))
 });
 function report(key){
  applyPeriod(Ranges.get('business','bulan-ini'));
  key=key||keys[0]?.[0];const title=keys.find(([k])=>k===key)?.[1];
  if(!title)return denied();
  const waiting=loadReport(key);if(waiting)return waiting;
  if(key==='laba')return profitView(head('Laporan',{tabs:tabs(keys.map(([id,n])=>[id,n,null,'#laporan/'+id]),key,'Laporan'),acts:B('Unduh Excel','rpt-excel','download','p',{disabled:!numbers().length})}));
  const data=remote.rows;let names=[],symbol=[],foot='',tip='',controls='';
  if(key==='piutang'){
   names=['Klien','Belum jatuh tempo','1–30 hari','31–60 hari','61–90 hari','>90 hari','Sisa'];
   asOf=remote.filters.tanggal;
   const clients=registry.clients.map(c=>[String(c.id),c.name]);
   controls=h`<input id="report-as" type="date" class="in" aria-label="Posisi piutang" min="2000-01-01" max="${today}" value="${asOf}">${orgFilter()}${pick('report-buyer','Klien',[['','Semua klien'],...clients],buyer)}`;
   for(const t of data.filter(t=>!t.foot)){
    t.lines.sort((a,b)=>(a.due||'9999').localeCompare(b.due||'9999'));
    const first=t.lines[0];
    t.note=J.companies[t.scope].code+' · '+(first.due?'Jatuh tempo '+dateID(first.due)+' · ':'')+ageLabel(first)
   }
   debtRows=data.slice();symbol=[1,2,3,4,5,6];foot='Posisi '+dateID(asOf)+' · Tanggal jatuh tempo terawal per klien dan perusahaan.';
  }else if(key==='penjualan'){
   names=[group==='month'?'Bulan':'Klien','Dasar penjualan','PPN','Ditagih','Uang masuk','Potongan'];

   controls=pick('report-group','Kelompokkan',[['month','Per bulan'],['buyer','Per klien']],group);symbol=[1,2,3,4,5];foot='Tanggal invoice dan tanggal pembayaran dihitung terpisah.';
  }else{
   names=['Produk','Perusahaan','Stok','Satuan','Rata-rata HPP','Nilai stok'];
   for(const t of data.filter(t=>!t.foot)){
    const product=boot.state.products.find(x=>x.sku===t.code);
    t.href=product?'#stok/'+product.id:''
   }
   symbol=[4,5];foot='Posisi hari ini · '+dateID(today)
  }

  reportRows=data;
  const columns=names.map((name,i)=>col(name,t=>{
   const val=t.row[i],money=symbol.includes(i)&&typeof val==='number',el=money?amount(val):typeof val==='number'?fmt(val):val;
   return t.foot?h`<b>${el}</b>`:el
  },{head:i===0,r:symbol.includes(i),p:i>0&&i!==names.length-1?2:1,
   sub:i===0?t=>t.foot&&key!=='penjualan'?'':key==='piutang'?t.note:key==='stok'?h`<span class="rpt-mobile">${t.row[1]} · ${fmt(t.row[2])} ${t.row[3]}</span>`:h`<span class="rpt-mobile">Ditagih ${amount(t.row[3])} · Uang masuk ${amount(t.row[4])}</span>`:null}));
  if(key==='piutang'||key==='stok'&&showAll())columns.push(col('',t=>t.foot?'':IB('eye',(key==='piutang'?'Umur piutang ':'Mutasi ')+t.row[0],key==='piutang'?'rpt-age':'rpt-stock',{small:true,data:{id:String(data.indexOf(t))}}),{acts:true,w:'50px'}));
  const table=tbl(data,columns,{cls:'rpt-data',caption:title,href:t=>t.foot||key==='piutang'||showAll()?'':t.href,empty:empty('Tidak ada data','Pilih periode atau filter lain.',null,'chart')});
  const top=head('Laporan',{tabs:tabs(keys.map(([id,n])=>[id,n,null,'#laporan/'+id]),key,'Laporan'),acts:B('Unduh Excel','rpt-excel','download','p',{disabled:!data.length})});
  const filterline=reportBar(h`${key==='penjualan'?period():''}${key==='piutang'?'':orgFilter()}${controls}`);
  last=remote.export;
  return page('Laporan',h`${top}${body(tip?banner('info','Laba proyek',tip):'',card('',h`${filterline}${table}`,{flush:true,foot:foot||''}))}`,'laporan')
 }
 AppData.register('laporan',report);
 AppData.steps.push(()=>{
  for(const [id,fn] of Object.entries({'report-as':v=>{if(v&&v>= '2000-01-01'&&v<=today)asOf=v;else warn('Pilih tanggal sampai hari ini.')},'report-buyer':v=>buyer=v,'report-group':v=>group=v,'report-status':v=>{filter=v;focusProject=''}})){
   const el=$('#'+id);if(el)el.onchange=e=>{fn(e.target.value);repaint()}
  }

 });
 on('rpt-excel',()=>{if(path[0]==='laporan'&&typeof last==='string'&&/^\/reports\/[-a-z]+\/export(?:\?|$)/.test(last))location.assign(last)});
 AppData.lookups.push(()=>[...keys.map(([k,n])=>({label:n,group:'Laporan',href:'#laporan/'+k,icon:'chart'})),{label:'Piutang awal',group:'Tagihan',href:'#tagihan/awal',icon:'receipt'},...all().map(t=>({label:t.id,group:'Tagihan',href:invoiceLink(t.p,t),sub:t.buyer,icon:'receipt'}))]);
})();
