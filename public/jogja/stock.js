'use strict';
// Inventory is scoped to the active company. A scan never commits a movement.
const Warehouse=(()=>{
 const R=AppData.retail,J=AppData.project,{button,option,numeric,form,body,today,code,minor,round,end,details}=Tools;
 let goods=load('workspace:goods',[]);
 const scope=()=>isK?storePrefix:J.company;
 const items=()=>goods.filter(x=>isK||x.org===scope());
 const product=id=>items().find(x=>x.id===id);
 const stock=()=>items().filter(x=>!x.service&&x.track!==false);
 const permissions=()=>!isCashier&&(isK||J.canScope(scope())&&J.org().active!==false);
 const canCost=()=>isOwner||!isK&&J.buy,canPost=()=>isK?!isCashier:AppData.authorized('adjust');
 const ledger=()=>load('workspace:inventory:'+scope(),{docs:[],counts:[]});

 function replace(){return false}
 const valueOf=x=>Number.isSafeInteger(x.value)?x.value:round(Math.round(x.stock*1000),x.cost??0);
 const reason=(v)=>v?.trim()?.length>=10;
 const scale=n=>Math.round(n*1000);
 const neg=()=>J.org().negative===true;
function mutation(){return false}
 let byCount='all',docState='',q='',filter='all',kind='',lineFilter='all',historyFilter='all',focusProduct='',draft=[],mode='in';
 const findProduct=text=>stock().find(x=>[x.id,x.sku,x.name,x.bc,x.pack?.bc,...x.codes||[]].filter(Boolean).some(k=>norm(k)===norm(text)));
 const label=(x)=>x.stock<0?'Minus':x.stock===0?'Habis':x.stock<=x.min?'Menipis':'Cukup';
 const num=n=>n==null?'–':h`<span class="num">${n<0?'−':''}${fmt(Math.abs(n)/1000)}</span>`;
 const inv=(x)=>st(label(x),x.stock<=0?'bad':x.stock<=x.min?'warn':'ok');
 function list(){
  const rows=stock().filter(x=>norm([x.name,x.sku,x.bc,x.pack?.bc,...x.codes||[]].join(' ')).includes(norm(q))).filter(x=>filter==='all'||filter==='low'&&x.stock>0&&x.stock<=x.min||filter==='out'&&x.stock===0||filter==='minus'&&x.stock<0||filter==='active'&&x.active!==false).sort((a,b)=>a.name.localeCompare(b.name,'id'));
  return tbl(rows,[isK&&col('',p=>R.thumb(p),{w:'54px',p:2,cls:'item-thumb'}),col(isK?'Produk':'Barang',x=>x.name,{head:true,sub:x=>x.sku+' · '+x.unit}),col('Batas',x=>fmt(x.min||0),{w:'112px',r:true,p:2}),col('Tersedia',x=>h`<span class="num" data-balance="${x.stock}">${fmt(x.stock)} ${x.unit}</span>`,{r:true,w:'136px'}),col('Status',inv,{stat:true,w:'108px'}),col('',x=>h`<div class="row">${button('Mutasi','#stok/'+x.id,x.id,'history')}${more('stock-menu',x.id,'Tindakan '+x.name)}</div>`,{acts:true,w:'154px'})],{caption:'Persediaan',href:x=>'#stok/'+x.id,cls:'item-list',empty:empty('Barang tidak ditemukan','Pilih filter lain atau cari kode yang berbeda.',B('Hapus filter','stock-reset'),'search')})
 }
 const sections=[['list','Persediaan',null,'#stok'],['mutasi','Riwayat stok',null,'#stok/mutasi'],['hitung','Hitung stok',null,'#stok/hitung']];
 const buttons=id=>h`${B('Keluarkan','stock-out','minus','',{data:{id}})}${B('Terima barang','stock-in','plus','p',{data:{id}})}`;
 const linkdoc=x=>'#stok/bukti/'+encodeURIComponent(x.no);
 function hist(db,id){
  if(id){
   const rows=db.moves.filter(x=>String(x.product_id)===id&&Ranges.within('stock',x.business_date)&&(!kind||norm([x.number,x.label].join(' ')).includes(norm(kind))));
   return tbl(rows,[col('Tanggal',x=>dateID(x.business_date),{head:true,sub:x=>x.number||'–'}),col('Jenis',x=>x.label),col('Perubahan',x=>h`<span class="num" data-quantity="${x.quantity}">${+x.quantity>0?'+':''}${fmt(+x.quantity)}</span>`,{r:true}),col('Saldo',x=>h`<span class="num" data-running="${x.running}">${fmt(+x.running)}</span>`,{r:true})],{href:x=>x.number?linkdoc({no:x.number}):'',caption:'Riwayat stok',empty:empty('Belum ada mutasi yang sesuai')})
  }
  const list=db.docs.filter(doc=>Ranges.within('stock',doc.date)&&(!docState||docState==='off'&&doc.reversed||docState==='on'&&!doc.reversed)&&(!id||doc.rows.some(y=>y.id===id))&&(historyFilter==='all'||historyFilter===doc.kind)&&(!kind||norm([doc.no,doc.memo,doc.by,doc.ref,...doc.rows.map(x=>x.name)].join(' ')).includes(norm(kind))));
  return tbl(list,[col('Nomor',x=>x.no,{head:true,sub:x=>x.memo}),col('Jenis',x=>x.kind),col('Tanggal',x=>dateID(x.date),{p:2}),col(id?'Perubahan':'Baris',x=>id?num(sum(x.rows.filter(a=>a.id===id),a=>a.q)):x.rows.length,{r:true}),col('Status',x=>st(x.reversed?'Dibatalkan':x.inverse?'Pembalik':'Tercatat',x.reversed?'warn':'ok'),{stat:true}),col('',x=>B('Buka',linkdoc(x),null,'t',{small:true}),{acts:true})],{href:linkdoc,caption:'Riwayat stok',empty:empty('Belum ada mutasi yang sesuai','Penerimaan, pengeluaran, dan penghitungan tersimpan di sini.')})
 }
 const historyCard=(db,id)=>bodyCard(h`<div id="stock-history" data-id="${id||''}">${hist(db,id)}</div>`,bar(h`${find('Cari bukti atau produk','wh-history',kind)}${pick('wh-history-kind','Jenis mutasi',[['all','Semua jenis'],...['Penerimaan','Pengeluaran','Penghitungan','Retur','Pembatalan','Penjualan','Pengiriman'].map(k=>[k,k])],historyFilter)}${Ranges.widget('stock')}${B(docState?'Status aktif':'Status','stock-period','filter')}`));
 on('stock-period',()=>form('Status mutasi',field('status','Status',docState,{full:true,options:[['','Semua'],['on','Berlaku'],['off','Dibatalkan']]}),(v,d)=>{docState=v.status;end(d)},{label:'Terapkan',extra:button('Hapus filter','clear-period','','x')}));
 on('clear-period',()=>{Ranges.set('stock','semua');docState=kind='';historyFilter='all';repaint()});
 function movementView(doc){
  if(!doc)return denied();const canCancel=!doc.inverse&&!doc.reversed&&(!doc.source||J.buy&&doc.source.startsWith('#pembelian/'))&&['Penerimaan','Pengeluaran'].includes(doc.kind);
  const inside=h`${head(doc.no,{crumb:crumb([['Stok','#stok'],['Riwayat stok','#stok/mutasi'],[doc.no]]),acts:h`${button('Cetak','stock-print',doc.no,'print')}${window.JogjaLabels.receipt(doc)}${canCancel?h`${doc.kind==='Penerimaan'&&isK?button('Retur pemasok','stock-return',doc.no,'undo'):''}${button('Batalkan','stock-cancel',doc.no,null,'d')}`:''}`})}${card(doc.kind,facts([['Tanggal',dateID(doc.date)+' · '+doc.time],['Petugas',doc.by],['Alasan',doc.memo],['Referensi',doc.ref||'–'],doc.inverse&&['Bukti asal',B(doc.inverse,'#stok/bukti/'+doc.inverse,null,'t')],doc.reversed&&['Dibatalkan',doc.reversed],doc.source&&(isK||canCost()||!doc.source.startsWith('#pembelian'))&&['Sumber',B('Buka catatan',doc.source,null,'t')]]))}${bodyCard(tbl(doc.rows,[col('Barang',x=>x.name,{head:true}),col('Sebelum',x=>num(x.before),{r:true}),col('Perubahan',x=>num(x.q),{r:true}),col('Sesudah',x=>num(x.after),{r:true}),canCost()&&col('Nilai',x=>x.delta==null?'Belum lengkap':amount(x.delta),{r:true,p:2})],{href:x=>'#stok/'+x.id}))}`;
  return page(doc.no,inside,'stok')
 }
 const readGoods=()=>{if(!isK)goods=load('workspace:goods',goods)};
 const staleLine=(id,snapshot)=>{
  const item=product(id);
  return !item||(item.lastCount||'')!==snapshot.last||(snapshot.seq!=null&&(item.seq||0)!==snapshot.seq)||scale(item.stock)!==snapshot.snapshot
 };
 function countPage(c){
  readGoods();
  if(!c)return denied();
  const editing=c.state==='draft',review=path[3]==='tinjau',eligible=stock().filter(x=>c.eligible?c.eligible.includes(x.id):x.active||x.stock||c.lines[x.id]),rows=eligible.filter(x=>review?c.lines[x.id]:lineFilter!=='missing'||!c.lines[x.id]);
  const changed=Object.entries(c.lines).filter(([id,line])=>staleLine(id,line)),old=changed.length>0;
  const title='Hitung stok',head1=head(c.id,{crumb:crumb([['Stok','#stok'],[title,'#stok/hitung'],[c.id]]),acts:editing?button('Batalkan','count-cancel',c.id,null,'t'):c.no?B('Buka bukti','#stok/bukti/'+c.no):''});
  const show=review||!editing;
  const counts=Object.values(c.lines),positive=counts.filter(x=>x.q>x.snapshot).length,negative=counts.filter(x=>x.q<x.snapshot).length;
  const summary=review&&editing?card('Ringkasan selisih',facts([['Lebih',positive+' barang'],['Kurang',negative+' barang'],['Sesuai',counts.length-positive-negative+' barang'],['Belum dihitung',Math.max(0,eligible.length-counts.length)+' barang']])):'';
  const actions=editing?h`<footer class="v3-actions">${review?B('Kembali menghitung','#stok/hitung/'+c.id):B('Tinjau selisih','#stok/hitung/'+c.id+'/tinjau','clipboard-check','p',{disabled:!counts.length})}${review&&canPost()?B('Posting penyesuaian','count-post','check','p',{disabled:old||!counts.length,data:{id:c.id}}):''}</footer>`:'';
  const list0=tbl(rows,[col('Barang',x=>x.name,{head:true,sub:x=>editing&&c.lines[x.id]&&staleLine(x.id,c.lines[x.id])?h`${x.sku} · ${x.unit} ${st('Hitung ulang','warn')}`:x.sku+' · '+x.unit}),show&&col('Saat dihitung',x=>c.lines[x.id]?num(c.lines[x.id].snapshot):'–',{r:true}),col('Fisik',x=>c.lines[x.id]?num(c.lines[x.id].q):'Belum dihitung',{r:true}),show&&col('Selisih',x=>c.lines[x.id]?num(c.lines[x.id].q-c.lines[x.id].snapshot):'–',{r:true}),editing&&col('',x=>h`<div class="row">${button(c.lines[x.id]?'Ubah':'Hitung','count-line',x.id,'edit')}${c.lines[x.id]?IB('trash','Hapus hitungan '+x.name,'count-remove',{data:{id:x.id},small:true}):''}</div>`,{acts:true,w:'175px'})],{caption:title,empty:empty('Tidak ada barang dalam pilihan ini')});
  return page(title,h`${head1}${old&&editing?banner('warn','Saldo stok berubah','Hitung ulang baris yang berubah.',B('Tampilkan perubahan','count-reload')):''}${review&&!canPost()?banner('info','Posting oleh Owner','Hasil hitung sudah dapat ditinjau.'):''}${bodyCard(list0,bar(h`${editing&&!review?h`${h`<label class="find">${icon('search')}<input id="stock-count-code" class="in" type="search" placeholder="Pindai kode" aria-label="Pindai kode lalu Enter"><span id="count-factor" class="tag" hidden></span></label><span class="small" id="count-message" role="status"></span>`}${pick('wh-missing','Tampilkan',[['all','Semua barang'],['missing','Belum dihitung']],lineFilter)}${isK?button('Produk baru','wh-register','','plus'):''}`:''}`,h`<span class="small muted">${Object.keys(c.lines).length} dari ${eligible.length} dihitung · ${c.scope==='selected'?'Barang terpilih':'Semua barang'}</span>`))}${summary||actions?h`<div class=\"stack-s\" style=\"margin-top:var(--g12,12px)\">${summary}${actions}</div>`:''}`,'stok')
 }
 function display(key='list',id){
  if(!permissions())return denied();
  const db=ledger();key=key||'list';
  if(key==='bukti')return movementView(db.docs.find(x=>x.no===id));
  if(key==='hitung'&&id)return countPage(db.counts.find(x=>x.id===id));
  if(['masuk','keluar'].includes(key))return order(key==='masuk'?'in':'out');
  if(!['list','mutasi','hitung'].includes(key)){
   const x=product(key);if(!x)return denied();
   return page(x.name,h`${head(x.name,{crumb:crumb([['Stok','#stok'],[x.name]]),acts:buttons(x.id)})}${card('Kartu stok',facts([['Kode',x.sku],['Tersedia',fmt(x.stock)+' '+x.unit],['Status',inv(x)],canCost()&&['Nilai persediaan',x.incomplete||x.value==null&&x.stock!==0?'Belum lengkap':amount(valueOf(x))]]),{acts:h`${button('Hitung','count-start',x.id,'clipboard-check')}${button('Cetak label','labels',x.id,'print')}${isK?button('Ubah','edit-product',x.id,'edit'):button('Barang & jasa','#barang',x.id,'package')}`})}${historyCard(db,x.id)}`,'stok')
  }
  let contents=key==='mutasi'?historyCard(db):key==='hitung'?bodyCard(tbl(db.counts.filter(x=>byCount==='all'||byCount===x.state),[col('Penghitungan',x=>x.id,{head:true,sub:x=>x.note}),col('Tanggal',x=>dateID(x.date)),col('Petugas',x=>x.by,{p:2}),col('Dihitung',x=>Object.keys(x.lines).length,{r:true}),col('Status',x=>st(({draft:'Sedang dihitung',posted:'Diposting',cancelled:'Dibatalkan'})[x.state],x.state==='draft'?'warn':'netral'),{stat:true})],{href:x=>'#stok/hitung/'+x.id,empty:empty('Belum ada penghitungan','Mulai hitungan fisik tanpa menampilkan stok sistem.',null,'clipboard-check')}),bar(pick('count-filter','Status penghitungan',[['all','Semua'],['draft','Sedang dihitung'],['posted','Diposting'],['cancelled','Dibatalkan']],byCount))):bodyCard(h`<div id="wh-rows">${list()}</div>`,bar(h`${h`<label class="find">${icon('search')}<input type="search" class="in" id="wh-query" placeholder="Cari barang" aria-label="Cari nama, SKU atau barcode" value="${q}" autocomplete="off"></label>`}${pick('wh-filter','Kondisi stok',[['all','Semua'],['active','Aktif'],['low','Menipis'],['out','Habis'],['minus','Minus']],filter)}`,B('Cetak label','labels-list','print','',{small:true,aria:'Cetak label',tip:'Cetak label',cls:'v3-stock-label'})));
  return page('Stok',h`${head('Stok',{tabs:tabs(sections,key,'Stok'),acts:key==='hitung'?B('Mulai hitung','count-start','plus','p'):buttons('')})}${contents}`,'stok')
 }
 function begin(dir,id){
  if(!permissions())return;mode=dir;draft=[];if(id&&product(id))draft=[{id,qty:1,pack:false,cost:product(id).cost||0}];
  go('#stok/'+(dir==='in'?'masuk':'keluar'))
 }
 const draftTable=()=>tbl(draft.map((row,i)=>({...row,i})),[col('Barang',x=>product(x.id)?.name||'Tidak tersedia',{head:true,sub:x=>mode==='out'?'Tersedia '+fmt(product(x.id)?.stock)+' '+product(x.id)?.unit:product(x.id)?.sku}),col('Jumlah',x=>h`<input type="number" class="in sc-qty" data-stock-qty="${x.i}" aria-label="Jumlah baris ${x.i+1}" value="${x.qty}" min="0.001" max="999999" step="0.001" required>`,{r:true,w:'132px'}),col('Satuan',x=>product(x.id)?.pack?h`<select class="sel" aria-label="Satuan baris ${x.i+1}" data-stock-pack="${x.i}">${opt([[0,product(x.id).unit],[1,product(x.id).pack.name+' (×'+product(x.id).pack.qty+')']],+x.pack)}</select>`:product(x.id)?.unit),mode==='in'&&canCost()&&col('Harga beli / satuan dasar',x=>h`<input type="number" class="in sc-qty" value="${x.cost}" data-stock-cost="${x.i}" aria-label="Harga beli ${x.i+1}" min="0" max="99999999999">`,{w:'199px'}),col('',x=>IB('trash','Hapus baris','stock-drop',{data:{id:x.i}}),{acts:true,w:'66px'})],{caption:'Rincian barang',empty:empty('Belum ada barang','Pindai kode atau pilih barang untuk memulai.',null,'boxes')});
 function order(dir){
  if(mode!==dir){draft=[];mode=dir}
  const incoming=dir==='in',title=incoming?'Terima barang':'Keluarkan barang';
  return page(title,h`${head(title,{crumb:crumb([['Stok','#stok'],[title]])})}<form id="stock-form" class="stack">${card('Rincian',h`<div class="fg fg-a">${option('reason',incoming?'Sumber':'Keperluan',(incoming?(isK?['Pembelian','Stok awal','Lainnya']:['Tanpa PO','Stok awal',...J.buy?['Dari pembelian']:[]]):['Untuk proyek','Rusak','Pemakaian internal','Hilang','Sampel','Lainnya']).map(v=>[v,v]))}${today()}${incoming?'':field('project','Proyek','',{options:[['','Pilih proyek'],...J.projects().filter(x=>!LJ.ro(x)&&x.order).map(x=>[x.id,x.name])]})}${field('ref','Referensi','',{optional:true})}${field('note','Catatan','',{optional:true})}</div>`)}${bodyCard(h`<div id="wh-draft">${draftTable()}</div><div class="small" id="stock-message" role="status"></div>`,bar(h`${h`<label class="find">${icon('search')}<input id="wh-scan" class="in" type="search" placeholder="Pindai kode" aria-label="Pindai kode atau SKU"><span id="scan-factor" class="tag" hidden aria-live="polite"></span></label>`}${pick('wh-pick','Pilih barang',[['','Pilih barang'],...stock().filter(x=>x.active!==false).map(x=>[x.id,x.name])],'')}`,isK&&incoming?button('Daftarkan','wh-register','','plus'):' '))}<div class="v3-actions">${B('Batalkan','stock-discard')}${send('Simpan '+(incoming?'penerimaan':'pengeluaran'),'check')}</div></form>`,'stok')
 }

 function validateInput(){
  const f=$('#stock-form');if(!f)return;
  const low=mode==='out'&&!neg()&&draft.find(x=>+x.qty>product(x.id)?.stock);
  const why=!draft.length?'Tambahkan setidaknya satu barang.':draft.some(x=>!minor(x.qty))?'Isi jumlah barang.':low?'Stok tidak cukup: tersedia '+fmt(product(low.id).stock)+' '+product(low.id).unit+'.':f.elements.reason.value==='Untuk proyek'&&!f.elements.project.value?'Pilih proyek aktif.':f.elements.reason.value==='Lainnya'&&!f.elements.note.value.trim()?'Jelaskan alasannya di Catatan.':'';
  $('#stock-message').textContent=why;$('[type=submit]',f).disabled=!!why;
 }
 function addLine(x,count=1){
  if(!x||!x.active&&x.active!==undefined||x.service)return tell('Barang aktif tidak ditemukan.','warn');
  const p=draft.find(row=>row.id===x.id);
  if(p)p.qty=Number(p.qty)+count;else draft.push({id:x.id,qty:count,pack:false,cost:x.cost??''});
  $('#scan-factor').hidden=true;validateInput();
  $('#wh-draft').innerHTML=String(draftTable());$('#wh-pick').value='';$('#wh-scan').value='';$('#wh-scan').focus()
 }
 function guardStock(next){
  const form=$('#stock-form');if(!form||form._saved||!form._changed&&!draft.length)return false;
  confirmAction('Buang isian?','Stok belum berubah. Isian yang belum disimpan akan hilang.','Buang',()=>{form._saved=true;draft=[];next()},true,'Tetap di sini');
  return true
 }
 function applyOrder(ev){
  ev.preventDefault();if(!permissions())return;const data=Object.fromEntries(new FormData(ev.target));
  if(!draft.length)return tell('Tambahkan setidaknya satu barang.','warn');
  if(data.reason==='Dari pembelian')return mode==='in'&&J.buy?go('#pembelian'):warn('Tidak memiliki akses pembelian.');
  if(data.reason==='Lainnya'&&!data.note.trim())return tell('Jelaskan alasannya di Catatan.','warn');
  const list=draft.map(x=>({id:x.id,q:(mode==='in'?1:-1)*minor(x.qty)*(x.pack?product(x.id).pack.qty:1),cost:mode==='in'&&canCost()&&x.cost!==''?+x.cost:undefined}));
  if(list.some(x=>!x.q||!Number.isSafeInteger(x.q)||x.cost!==undefined&&(!Number.isSafeInteger(x.cost)||x.cost<0)))return tell('Isi jumlah dan nilai yang valid.','warn');
  const p=data.reason==='Untuk proyek'?J.findProject(data.project):null;
  if(data.reason==='Untuk proyek'&&(!p||LJ.ro(p)))return warn('Pilih proyek aktif.');
  const title=mode==='in'?'Penerimaan':'Pengeluaran';
  confirmAction('Simpan '+title.toLowerCase()+'?',facts([['Tanggal',dateID(data.date)],['Alasan',data.reason],...list.map(x=>[product(x.id).name,fmt(Math.abs(x.q)/1000)+' '+product(x.id).unit])]),'Simpan',()=>{
return Bridge.movement(mode,data,list,p)
  })
 }
 on('stock-reset',()=>{q='';filter='all';repaint()});
 on('wh-register',()=>{if(isK&&permissions())AppData.catalogForm?.(null,false,true)});
 on('again-in',()=>{closeDialog();begin('in')});
 on('stock-in',(_,d)=>begin('in',d.id));on('stock-out',(_,d)=>begin('out',d.id));
 on('stock-drop',(_,d)=>{draft.splice(+d.id,1);$('#wh-draft').innerHTML=String(draftTable());validateInput()});
 on('stock-discard',()=>go('#stok'));
 openWith('stock-menu',(el,d)=>pop(el,menu([['stock-in','Terima barang','plus',d.id],['stock-out','Keluarkan','minus',d.id],['count-start','Hitung stok','clipboard-check',d.id],['labels','Cetak label','print',d.id]]),{align:'end'}));
 on('move-stock',(_,d)=>begin('in',d.id));
 on('stock-cancel',(_,d)=>{
  const x=ledger().docs.find(a=>a.no===d.id);
  if(!x||x.inverse||x.reversed||x.source&&(!J.buy||!x.source.startsWith('#pembelian/'))||!['Penerimaan','Pengeluaran'].includes(x.kind))return;
  form('Batalkan '+x.no,field('text','Alasan','',{area:true,required:true,full:true,note:'Minimal 10 karakter.'}),(v,dlg)=>{
   if(!reason(v.text))return warn('Tuliskan sedikitnya 10 karakter.');
return Bridge.submit('POST','/stock/records/'+x.serverId+'/cancel',{reason:v.text},'#stok/mutasi')
  },{label:'Batalkan bukti',danger:true})
 });
 on('labels',(_,d)=>{if(!permissions())return;let x=product(d.id);if(x)Tools.label(x,[...new Set([x.sku,x.bc,...x.codes||[],x.pack?.bc].filter(Boolean))])});
 on('labels-list',()=>{if(permissions())window.JogjaLabels.queue()});
 on('count-start',(_,v)=>{
  if(!permissions())return;const list=stock().filter(x=>x.active||x.stock);
  const d=form('Mulai hitung stok',h`${option('scope','Cakupan',[['all','Semua barang'],['selected','Barang terpilih']],v.id?'selected':'all',{full:true})}
    <div class="full" id="count-picks"><label class="find">${icon('search')}<input class="in" type="search" placeholder="Cari barang" aria-label="Cari barang" id="count-search"></label>
    <ul class="picks">${list.map(x=>h`<li><label class="ck"><input type="checkbox" name="product" value="${x.id}"${at({checked:x.id===v.id})}><span>${x.name}<small>${x.sku}</small></span></label></li>`)}</ul></div>`,(data,d,f)=>{
     const ids=new FormData(f).getAll('product').map(Number);
     if(data.scope==='selected'&&!ids.length)return warn('Pilih barang untuk dihitung.',d);
     return Bridge.startCount({...data,ids})
   },{label:'Mulai'});
  const scope=$('[name=scope]',d),search=$('#count-search',d);
  scope.onchange=()=>$('#count-picks',d).hidden=scope.value!=='selected';scope.onchange();
  search.oninput=()=>{for(const li of $$('#count-picks li',d))li.hidden=!norm(li.textContent).includes(norm(search.value))};
 });
 function line(id,increment=0){
  if(!permissions())return;readGoods();
  const db=ledger(),x=product(id),c=db.counts.find(y=>y.id===path[2]);if(!c||!x||c.state!=='draft')return;
  if(c.eligible&&!c.eligible.includes(id))return tell('Barang tidak termasuk dalam hitungan.','warn');
  const prev=c.lines[id];
  form('Hitung '+x.name,h`${numeric('physical','Jumlah fisik ('+x.unit+')',increment?(prev?.q||0)/1000+increment:prev?prev.q/1000:'',0,{step:.001,full:true})}<div class="full" role="status" data-count-note></div>`,async(v,d)=>{
   const qty=minor(v.physical);if(qty===null)return warn('Gunakan hingga tiga angka desimal.');
   readGoods();
   if(JSON.stringify(db)!==JSON.stringify(ledger())||!product(id)||(product(id).seq||0)!==(x.seq||0))return warn('Saldo berubah. Buka ulang hitungan barang ini.',d);
const result=await Bridge.countLine(c,id,qty);
   if(result===false){$('[data-count-note]',d).textContent='Belum tersimpan. Periksa koneksi dan coba lagi.';$('button[type=submit]',d).textContent='Coba lagi'}
  })
 }
 on('count-line',(_,v)=>line(v.id));
 on('count-reload',()=>{const c=ledger().counts.find(y=>y.id===path[2]);if(c)modal('Hitung ulang',menu(Object.keys(c.lines).filter(id=>staleLine(id,c.lines[id])).map(id=>['retry-count',product(id)?.name||id,'refresh',id])),closeBtn('Tutup'))});
 on('retry-count',(_,v)=>{closeDialog();line(v.id)});
on('count-remove',(_,v)=>Bridge.countLine(ledger().counts.find(x=>x.id===path[2]),v.id,null))
on('count-cancel',(_,v)=>confirmAction('Batalkan penghitungan?','Tidak ada saldo stok yang diubah.','Batalkan hitungan',()=>Bridge.submit('DELETE','/stock/counts/'+v.id,{},'#stok/hitung'),true));
 on('count-post',(_,v)=>{
  if(!canPost()||!permissions())return;readGoods();const db=ledger(),c=db.counts.find(y=>y.id===v.id);
  if(c?.state!=='draft'||!Object.keys(c.lines).length)return;
  if(Object.entries(c.lines).some(([id,x])=>staleLine(id,x)))return repaint();
  const rows=Object.entries(c.lines).map(([id,o])=>({id,q:o.q-o.snapshot}));
  confirmAction('Posting penyesuaian?',facts(rows.map(x=>[product(x.id).name,num(x.q)])),'Posting',()=>{
   if(!permissions()||!canPost())return;readGoods();const fresh=ledger().counts.find(y=>y.id===c.id);
   if(JSON.stringify(c)!==JSON.stringify(fresh)||Object.entries(c.lines).some(([id,x])=>staleLine(id,x))){repaint();return tell('Daftar berubah. Buka lagi hasil hitung.','warn')}
return Bridge.postCount(c)
  })
 });
 AppData.steps.push(()=>{
  if($('#count-filter'))$('#count-filter').onchange=e=>{byCount=e.target.value;repaint()};
  const update=()=>{$('#wh-rows').innerHTML=String(list())};
  if($('#wh-query')){$('#wh-query').oninput=e=>{q=e.target.value;update()};$('#wh-filter').onchange=e=>{filter=e.target.value;update()}}
  if($('#wh-history')){
   const refresh=()=>{const dest=$('#stock-history');dest.innerHTML=String(hist(ledger(),dest.dataset.id))};
   $('#wh-history').oninput=e=>{kind=e.target.value;refresh()};$('#wh-history-kind').onchange=e=>{historyFilter=e.target.value;refresh()}
  }
  if($('#stock-form')){
   $('#wh-scan').oninput=e=>{const m=e.target.value.match(/^([1-9][0-9]{0,4})[*]/),badge=$('#scan-factor');badge.hidden=!m;badge.textContent=m?'×'+m[1]:''};
    $('#wh-scan').onkeydown=e=>{if(e.key==='Enter'){
      e.preventDefault();const m=e.target.value.trim().match(/^(?:([1-9][0-9]{0,4})[*])?(.+)$/);
      const x=m&&findProduct(m[2]);if(x)addLine(x,Number(m[1]||1));else{$('#stock-message').textContent='Kode '+e.target.value+' tidak dikenal.';e.target.value=''}
    }};
   $('#wh-pick').onchange=e=>{if(e.target.value)addLine(product(e.target.value))};
   $('#stock-form').onsubmit=applyOrder;
   const form=$('#stock-form'),owner=form.elements.project;
   let prior=form.elements.reason.value;
   const refresh=()=>{
    const reason=form.elements.reason;
    if(reason.value==='Dari pembelian'){
     reason.value=prior;
     if(J.buy&&mode==='in'&&permissions())go('#pembelian');
     return
    }
    prior=reason.value;
    if(!owner)return;
    const required=reason.value==='Untuk proyek';
    owner.closest('.fld').hidden=!required;owner.required=required;owner.disabled=!required;
    if(!required)clearField(owner)
   };
   form.elements.reason.onchange=refresh;refresh();
   $('#stock-form').oninput=e=>{const t=e.target;if(t!==form.elements.reason||t.value!=='Dari pembelian')form._changed=true;if(t.dataset.stockQty!=null)draft[+t.dataset.stockQty].qty=t.value;if(t.dataset.stockCost!=null)draft[+t.dataset.stockCost].cost=t.value;if(t.dataset.stockPack!=null)draft[+t.dataset.stockPack].pack=!!+t.value;validateInput()};
   validateInput();form.addEventListener('change',validateInput);

  }
  if($('#wh-missing')){$('#wh-missing').onchange=e=>{lineFilter=e.target.value;repaint()};const scan=$('#stock-count-code'),factor=$('#count-factor'),note=$('#count-message');
    scan.oninput=()=>{const m=scan.value.match(/^([1-9][0-9]{0,4})[*]/);factor.hidden=!m;factor.textContent=m?'×'+m[1]:''};
    scan.onkeydown=e=>{if(e.key==='Enter'){
     e.preventDefault();const m=scan.value.trim().match(/^(?:([1-9][0-9]{0,4})[*])?(.+)$/);if(!m)return;
     const x=findProduct(m[2]),all=items().find(x=>x.sku===m[2]);scan.value='';factor.hidden=true;
     note.textContent=x?'':all?.service?'Jasa tidak dapat dihitung.':'Kode '+m[2]+' tidak dikenal.';
     if(x)line(x.id,Number(m[1]||1))
    }}}
 });
 AppData.register('stok',display);
 AppData.lookups.push(()=>permissions()?[{group:'Tindakan',label:'Terima barang',icon:'inbox',href:'#stok/masuk'},{group:'Tindakan',label:'Hitung stok',icon:'clipboard-check',href:'#stok/hitung'},...!isK?items().map(x=>({group:'Barang',icon:'package',label:x.name,sub:x.sku,terms:x.bc,href:x.service?'#barang':'#stok/'+x.id})):[]]:[]);
 return {guardStock,allGoods:()=>goods,items,stock,product,findProduct,replace,mutation,ledger,valueOf,addLine,canCost,permissions}
})();
