'use strict';
(()=>{
const J=AppData.project,R=AppData.retail,{button,option,field:unused,numeric,body,form,end,details,attachment,code}=Tools;
const areas=isK?[['toko','Profil toko'],['pembayaran','Metode pembayaran'],['satuan','Satuan'],['pengguna','Pengguna'],['audit','Riwayat aktivitas'],['cadangan','Backup & pemulihan']]:[['perusahaan','Perusahaan'],['pengguna','Pengguna'],['audit','Riwayat aktivitas'],['cadangan','Backup & pemulihan'],['perangkat','Perangkat ini']];
const grants=[['purchases','Pembelian dan harga beli'],['profit','Laba proyek'],['reports','Laporan dan nilai uang di Beranda'],['import','Impor data'],['adjust','Posting penyesuaian stok']];
const refresh=(msg)=>{repaint();if(msg)tell(msg)};
const privateAction=fn=>{if(!isOwner)return;if(boot.state.confirmed)return fn();return Bridge.confirmPassword(fn)};
AppData.privateAction=privateAction;
const staff=AppData.roles;
let uq='',roleFilter='all',historyLimit=30,histQ='',fArea='all';
// Show the current company's own header before issuing a document. The issued PDF still uses its stored snapshot.
AppData.letterheadPreview=(c,k)=>{
 const line=Docs.library(k)?.letter;
 const place=[c.office,c.city].filter(Boolean).join(', '),contact=[c.phone?'Telp. '+c.phone:'',c.email].filter(Boolean).join(' · ');
 return card('Pratinjau kop surat',h`<div class="co-letter" data-test="letterhead-preview"><div class="co-word">${c.logo?.data?h`<img src="${c.logo.data}" alt="">`:c.name}</div><div class="co-identity"><b>${c.name}</b>${[place,line,contact,c.npwp?'NPWP '+c.npwp:''].filter(Boolean).map(v=>h`<div>${v}</div>`)}</div></div>`)
};
function usersTable(){
 const list=staff().filter(x=>(roleFilter==='all'||x.role===roleFilter)&&norm(x.name+' '+x.email).includes(norm(uq)));
 return tbl(list,[col('Nama',x=>x.name,{head:true,sub:x=>x.email}),col('Peran',x=>x.job),col('Akses',x=>x.role==='owner'?'Semua':isK?(x.role==='cashier'?'Penjualan':'Operasional'):x.grants?.length+' perusahaan',{p:2}),col('Status',x=>st(!x.active?'Nonaktif':x.reset?'Ganti sandi':'Aktif',!x.active?'netral':x.reset?'warn':'ok'),{stat:true}),col('',x=>h`<div class="row">${button('Buka','user-edit',x.id,'edit')}${x.id!=='owner'?more('user-actions',x.id,'Kelola '+x.name):''}</div>`,{acts:true,w:'150px'})],{caption:'Pengguna'})
}
function users(){
 return bodyCard(h`<div id="people-rows">${usersTable()}</div>`,bar(h`${find('Cari pengguna atau email','users-find',uq)}${pick('users-role','Peran',[['all','Semua peran'],...AppData.people.map(([id,label])=>[id,label])],roleFilter)}`))
}
function userEdit(id){
 if(!isOwner)return;const rows=staff(),u=rows.find(y=>y.id===id),special=u?.role==='owner';
 if(special)return go('akun');
 const roles=AppData.people.filter(x=>x[0]!=='owner'),sites=isK?[]:Object.entries(J.companies).map(([k,c])=>[k,c.name]);
 const access=u?.grants||[sites[0]?.[0]];
 form(u?'Akses pengguna':'Tambah pengguna',h`${field('name','Nama',u?.name||'',{required:true,limit:90})}${field('email','Email',u?.email||'',{type:'email',required:true,limit:255})}${option('role','Peran',roles.map(([k,n])=>[k,n]),u?.role||roles[0][0])}${isK?'':h`<div class="fld full"><b>Akses perusahaan</b>${sites.map(([k,n])=>choice('site-'+k,n,access.includes(k)))}</div><div class="fld full"><b>Izin tambahan</b>${grants.map(([id,name])=>choice('grant-'+id,name,u?!!u[id]:id==='purchases'))}</div>`}`,(v,d)=>{
  if(rows.some(x=>x.id!==id&&norm(x.email)===norm(v.email)))return warn('Alamat email sudah digunakan.');
  const sitesSelected=sites.filter(([k])=>v['site-'+k]).map(([k])=>k);
  if(!isK&&!sitesSelected.length)return warn('Pilih minimal satu perusahaan.');
  const x={...(u||{id:code('AC'),active:true,reset:true}),name:v.name.trim(),email:norm(v.email),role:v.role,job:roles.find(y=>y[0]===v.role)[1],...isK?{}:{grants:sitesSelected}};
  if(!isK)grants.forEach(([id])=>x[id]=!!v['grant-'+id]);
 return Bridge.staff(x,u?.id)
 },{label:u?'Simpan akses':'Tambah pengguna'})
}
on('user-edit',(_,d)=>privateAction(()=>userEdit(d.id)));
openWith('user-actions',(el,d)=>{const x=staff().find(t=>t.id===d.id);if(!isOwner||!x||x.role==='owner')return;pop(el,menu([['user-reset','Reset kata sandi','lock',x.id],!isK&&['user-two','Reset verifikasi dua langkah','shield',x.id],['user-active',x.active?'Nonaktifkan':'Aktifkan','refresh',x.id]]),{align:'end'})});
for(const op of ['reset','two','active'])on('user-'+op,(_,d)=>privateAction(()=>{
 const x=staff().find(t=>t.id===d.id);if(!x||x.role==='owner')return;
 const message=op==='reset'?'Reset kata sandi':op==='two'?'Reset verifikasi dua langkah':x.active?'Nonaktifkan pengguna':'Aktifkan pengguna';
 confirmAction(message+'?',x.name+' · '+x.email,'Konfirmasi',()=>{
 return Bridge.staffAction(x,op)
 })
}));
function auditRows(){
 const base=AppData.audit().filter(x=>(!fArea||fArea==='all'||fArea===x.area)&&norm(x.action+' '+x.by+' '+x.detail).includes(norm(histQ)));
 return h`${tbl(base.slice(0,historyLimit),[col('Aktivitas',x=>x.action,{head:true,sub:x=>x.detail||x.area}),col('Pelaku',x=>x.by),col('Tanggal',x=>dateID(x.date)),col('Waktu',x=>x.time+' WIB')],{caption:'Aktivitas',empty:empty('Belum ada aktivitas yang sesuai','Catatan muncul setelah tindakan disimpan.',null,'history')})}${historyLimit<base.length?B('Muat lagi','audit-next'):''}`
}
function activity(){
 return bodyCard(h`<div id="events-live">${auditRows()}</div>`,bar(h`${find('Cari catatan atau pelaku','events-q',histQ)}${pick('events-area','Modul',[['all','Semua modul'],...[...new Set(AppData.audit().map(x=>x.area))].map(x=>[x,x])],fArea)}`))
}
on('audit-next',()=>{historyLimit+=30;refresh()});
function device(){
 const cfg=load('personal:device',{paper:'58 mm',audio:false,scanner:'Enter',size:'A4'});
 return body(card('Pemindai',body(find('Pindai kode lalu Enter','device-scan'),h`<div role="status" id="device-result" class="muted small"></div>`)),card('Preferensi cetak',h`<form id="device-options" class="stack"><div class="fg fg-a">${option('paper','Lebar kertas',['58 mm','80 mm','A4'].map(x=>[x,x]),cfg.paper)}${option('scanner','Akhir pemindaian',['Enter','Tab'].map(x=>[x,x]),cfg.scanner)}${choice('audio','Bunyi setelah pemindaian',cfg.audio)}
 ${numeric('gapMs','Jeda antar karakter (ms)',cfg.gapMs||50,10,{max:200})}
 ${choice('scannerAttached','Scanner terpasang (sembunyikan keyboard layar)',!!cfg.scannerAttached)}</div><div class="row-w">${send('Simpan','check')}${button('Uji bunyi','device-sound','','keyboard')}${isK?button('Cetak struk uji','test-slip','','print'):button('Cetak label uji','test-label','','print')}</div></form>`),card('Akses perangkat',facts([['Penyimpanan','Peramban lokal'],['Pintasan','Tambahkan halaman ke penanda peramban.']]),{foot:B('Pintasan','keys','keyboard','t')}))
}
function tone(){try{const c=new AudioContext(),s=c.createOscillator(),a=c.createGain();s.frequency.value=880;a.gain.value=.05;s.connect(a);a.connect(c.destination);s.start();s.stop(c.currentTime+.09);s.onended=()=>c.close()}catch{tell('Bunyi tidak tersedia di perangkat ini.','warn')}}
on('device-sound',tone);
on('test-slip',(_,d)=>{const x=AppData.shop();Tools.printView('Struk uji',h`<div class="printed-slip"><h2>${x.name}</h2><p>${x.address}</p><hr><strong>UJI CETAK</strong>${facts([['Kertas',load('personal:device',{}).paper||'58 mm'],['Pena × 2',amount(6000)],['Jumlah',amount(6000)]])}<hr>${x.footer||'Terima kasih'}</div>`)});
on('test-label',()=>window.JogjaLabels.testLabel());
AppData.steps.push(()=>{
 if($('#users-find')){
  const draw=()=>$('#people-rows').innerHTML=String(usersTable());
  $('#users-find').oninput=e=>{uq=e.target.value;draw()};$('#users-role').onchange=e=>{roleFilter=e.target.value;draw()}
 }
 if($('#events-q')){
  const draw=()=>$('#events-live').innerHTML=String(auditRows());
  $('#events-q').oninput=e=>{histQ=e.target.value;draw()};$('#events-area').onchange=e=>{fArea=e.target.value;draw()}
 }
 if($('#device-options')){
  const options=$('#device-options'),scan=$('#device-scan'),result=$('#device-result');
  options.onsubmit=e=>{
   e.preventDefault();
   const cfg=Object.fromEntries(new FormData(options));cfg.scannerAttached=options.elements.scannerAttached.checked;
   cfg.audio=options.elements.audio.checked;cfg.gapMs=Number(cfg.gapMs);
   if(!Number.isInteger(cfg.gapMs)||cfg.gapMs<10||cfg.gapMs>200)return markField(options.elements.gapMs,'Pilih jeda antara 10 dan 200 ms.');
   if(!save('personal:device',cfg))return tell('Peramban tidak dapat menyimpan preferensi perangkat.','warn');
   scan.inputMode=cfg.scannerAttached?'none':'search';tell('Pengaturan perangkat disimpan.')
  };
  let previous='',time=0,accepted=0;
  scan.inputMode=load('personal:device',{}).scannerAttached?'none':'search';
  scan.onkeydown=e=>{
   const cfg=load('personal:device',{}),q=e.target.value.trim();
   if(!['Enter',cfg.scanner].includes(e.key)||!q)return;e.preventDefault();
   const now=performance.now(),repeat=q===previous&&now-time<250;
   previous=q;time=now;scan.value='';
   if(!repeat)accepted++;
   const x=Warehouse.findProduct(q);
   result.textContent=(x?x.name+' · ':'')+'Terbaca '+q+' ('+q.length+' karakter) · akhiran '+e.key+'. '+(repeat?'Bacaan ganda: ditahan':accepted>=3?'Scanner siap dipakai.':'');
   if(!repeat&&cfg.audio)tone()
  };
 }
});

function backup(){return JogjaVault.view()}
function settings(key){
 if(!isOwner){if(!isK&&!isCashier)return page('Pengaturan',h`${head('Pengaturan',{acts:B('Profil dan keamanan','#akun','user')})}${device()}`,'pengaturan');return denied()}
 const list=areas.filter(([k])=>k!=='satuan');
 key=key||list[0][0];if(!areas.some(x=>x[0]===key))return denied();
 const acts={toko:['Ubah profil','shop-edit','edit'],pembayaran:['Tambah metode','method-edit','plus'],pengguna:['Tambah pengguna','user-edit','user-plus'],cadangan:null,perusahaan:['Tambah perusahaan','company-new','plus']};
 const action=acts[key];
 const top=head('Pengaturan',{tabs:tabs(areas.map(([id,name])=>[id,name,null,id==='satuan'?'#produk/satuan':'#pengaturan/'+id]),key,'Pengaturan'),acts:key==='cadangan'?JogjaVault.action():action?B(...action,'p',{data:{id:''}}):''});
 const fn=({pengguna:users,audit:activity,cadangan:backup,perangkat:device,perusahaan:()=>AppData.companyView?.()||card('Perusahaan',facts([['Nama',J.org().name],['Alamat',J.org().office]]))})[key];
 if(!fn)return denied();return page(key==='cadangan'?'Backup & Pemulihan':'Pengaturan',h`${top}${fn()}`,'pengaturan')
}
AppData.register('pengaturan',(key)=>settings(key||'perusahaan'));
AppData.register('perangkat',()=>page('Perangkat ini',h`${head('Perangkat ini')}${device()}`,isK?'perangkat':'pengaturan'));
AppData.lookups.push(()=>isOwner?areas.map(([id,label])=>({label,icon:'settings',group:'Pengaturan',href:id==='satuan'?'#produk/satuan':'#pengaturan/'+id})):[]);
})();
